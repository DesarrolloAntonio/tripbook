<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCA\Tripbook\Sync\Validator\UrlField;

/**
 * Pure parser for importing places from GeoJSON (including Google Maps Takeout `Saved Places.json`),
 * KML (Google My Maps, Organic Maps, OsmAnd), GPX waypoints, and CSV (Google Takeout saved lists or
 * generic spreadsheets with comma, semicolon or tab separators).
 *
 * @psalm-type ParsedPlace = array{
 *     name: string,
 *     description: ?string,
 *     latitude: ?float,
 *     longitude: ?float,
 *     locationText: ?string,
 *     category: ?string,
 *     status: ?string,
 *     rating: ?int,
 *     link: ?string,
 *     tags: list<string>,
 * }
 */
final class PlaceImportParser {
	public const int MAX_BYTES = 5 * 1024 * 1024;
	public const int MAX_ARCHIVE_BYTES = 10 * 1024 * 1024;
	public const int MAX_PLACES = 500;
	private const int MAX_NAME_LENGTH = 255;
	public const int MAX_ARCHIVE_ENTRIES = 200;
	private const int MAX_ARCHIVE_UNCOMPRESSED_TOTAL = 15 * 1024 * 1024;
	private const float MERGE_NAME_RADIUS_M = 150.0;
	private const string TOO_MANY_PLACES = 'At most ' . self::MAX_PLACES . ' places per import';
	/** Why a readable file gave no place: an empty list in an archive is nothing to tell the user about. */
	private const array NOTHING_IN_FILE = [
		'No valid places found in this CSV file',
		'No placemarks found in this KML file',
		'No waypoints found in this GPX file',
	];
	private const array PLANNED_LIST_NAMES = ['want to go', 'quiero ir', 'por visitar', 'wishlist', 'to visit'];

	/**
	 * @return array{format: 'geojson'|'kml'|'gpx'|'csv', places: list<ParsedPlace>, skippedInvalid: int, skippedFiles: list<string>}
	 * @throws ValidationFailed invalid, unsupported, empty or oversized input
	 */
	public static function parse(string $content, ?string $fileName = null): array {
		if (strlen($content) > self::MAX_BYTES) {
			throw new ValidationFailed(['content' => 'File is too large (maximum 5 MB)']);
		}
		// Strip UTF-8 BOM if present.
		if (str_starts_with($content, "\xEF\xBB\xBF")) {
			$content = substr($content, 3);
		}
		if (!mb_check_encoding($content, 'UTF-8')) {
			throw new ValidationFailed(['content' => 'File must be valid UTF-8 text']);
		}
		$trimmed = trim($content);
		if ($trimmed === '') {
			throw new ValidationFailed(['content' => 'File content is empty']);
		}

		$ext = $fileName !== null ? strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) : '';

		if ($trimmed[0] === '{' || $trimmed[0] === '[' || $ext === 'json' || $ext === 'geojson') {
			return self::parseGeoJson($trimmed);
		}
		if ($trimmed[0] === '<' || $ext === 'kml' || $ext === 'gpx' || $ext === 'xml') {
			return self::parseXml($trimmed);
		}
		return self::parseCsv($trimmed);
	}

	/**
	 * @return array{format: 'geojson', places: list<ParsedPlace>, skippedInvalid: int, skippedFiles: list<string>}
	 * @throws ValidationFailed
	 */
	private static function parseGeoJson(string $json): array {
		try {
			/** @var mixed $decoded */
			$decoded = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			throw new ValidationFailed(['content' => 'Not a valid JSON / GeoJSON file']);
		}
		if (!is_array($decoded)) {
			throw new ValidationFailed(['content' => 'JSON root must be an object or array']);
		}

		if (($decoded['type'] ?? null) === 'FeatureCollection' && is_array($decoded['features'] ?? null)) {
			/** @var array<array-key, mixed> $features */
			$features = $decoded['features'];
		} elseif (($decoded['type'] ?? null) === 'Feature') {
			$features = [$decoded];
		} elseif (array_is_list($decoded)) {
			$features = $decoded;
		} else {
			throw new ValidationFailed(['content' => 'Unsupported JSON structure; expected a GeoJSON FeatureCollection or Feature']);
		}

		$places = [];
		$skipped = 0;
		/** @var mixed $feature */
		foreach ($features as $feature) {
			if (!is_array($feature)) {
				$skipped++;
				continue;
			}
			$parsed = self::parseGeoJsonFeature($feature);
			if ($parsed === null) {
				$skipped++;
				continue;
			}
			$places[] = $parsed;
			if (count($places) > self::MAX_PLACES) {
				throw new ValidationFailed(['content' => self::TOO_MANY_PLACES]);
			}
		}

		if ($places === []) {
			throw new ValidationFailed(['content' => 'No valid places found in this GeoJSON file']);
		}
		return ['format' => 'geojson', 'places' => $places, 'skippedInvalid' => $skipped, 'skippedFiles' => []];
	}

	/**
	 * @param array<array-key, mixed> $feature
	 * @return ?ParsedPlace
	 */
	private static function parseGeoJsonFeature(array $feature): ?array {
		/** @var mixed $geometry */
		$geometry = $feature['geometry'] ?? null;
		if (is_array($geometry) && in_array($geometry['type'] ?? null, ['LineString', 'MultiLineString'], true)) {
			// A route is not a place.
			return null;
		}
		/** @var array<string, mixed> $props */
		$props = is_array($feature['properties'] ?? null) ? $feature['properties'] : $feature;
		/** @var array<string, mixed> $location */
		$location = is_array($props['location'] ?? null)
			? $props['location']
			: (is_array($props['Location'] ?? null) ? $props['Location'] : []);
		$isTakeout = self::isGoogleTakeoutFeature($props);

		[$lat, $lon] = self::extractGeoJsonCoords($geometry, $isTakeout);
		if ($lat === null) {
			/** @var mixed $geoCoords */
			$geoCoords = $location['Geo Coordinates'] ?? $location['geo_coordinates'] ?? null;
			if (is_array($geoCoords)) {
				[$lat, $lon] = self::pairCoords(
					$geoCoords['Latitude'] ?? $geoCoords['latitude'] ?? null,
					$geoCoords['Longitude'] ?? $geoCoords['longitude'] ?? null,
					$isTakeout,
				);
			}
		}
		if ($lat === null) {
			[$lat, $lon] = self::pairCoords(
				$props['latitude'] ?? $props['lat'] ?? $location['latitude'] ?? null,
				$props['longitude'] ?? $props['lon'] ?? $props['lng'] ?? $location['longitude'] ?? null,
				$isTakeout,
			);
		}

		$link = self::firstUrl([
			$props['google_maps_url'] ?? null,
			$props['Google Maps URL'] ?? null,
			$props['url'] ?? null,
			$props['link'] ?? null,
			$props['website'] ?? null,
		]);
		if ($lat === null && $link !== null) {
			[$lat, $lon] = self::coordsFromUrl($link);
		}

		$address = self::firstString([
			$location['address'] ?? null,
			$location['Address'] ?? null,
			$props['locationText'] ?? null,
			$props['location_text'] ?? null,
			$props['address'] ?? null,
			is_string($props['location'] ?? null) ? $props['location'] : null,
		]);

		$name = self::firstString([
			$location['name'] ?? null,
			$location['Business Name'] ?? null,
			$location['BusinessName'] ?? null,
			$props['Title'] ?? null,
			$props['title'] ?? null,
			$props['name'] ?? null,
			$props['Name'] ?? null,
			$props['label'] ?? null,
			$address,
		]);
		if ($name === null) {
			return null;
		}

		$description = self::firstString([
			$props['Comment'] ?? null,
			$props['comment'] ?? null,
			$props['description'] ?? null,
			$props['Description'] ?? null,
			$props['notes'] ?? null,
			$props['note'] ?? null,
			$props['Note'] ?? null,
		]);

		return self::normalizePlace([
			'name' => $name,
			'description' => $description,
			'latitude' => $lat,
			'longitude' => $lon,
			'locationText' => $address,
			'category' => $props['category'] ?? null,
			'status' => $props['status'] ?? null,
			'rating' => $props['rating'] ?? null,
			'link' => $link,
			'tags' => self::extractTags($props['tags'] ?? $props['Tags'] ?? null),
		]);
	}

	/**
	 * Whether a GeoJSON feature's properties match a Google Maps Takeout export (which emits
	 * `[0, 0]` as a placeholder when an entry has no coordinates).
	 *
	 * @param array<string, mixed> $props
	 */
	private static function isGoogleTakeoutFeature(array $props): bool {
		if (isset($props['google_maps_url']) || isset($props['Google Maps URL']) || isset($props['Published'])) {
			return true;
		}
		if (is_array($props['Location'] ?? null)) {
			return true;
		}
		return is_array($props['location'] ?? null)
			&& (isset($props['location']['country_code']) || isset($props['location']['address']));
	}

	/**
	 * @return array{?float, ?float}
	 */
	private static function extractGeoJsonCoords(mixed $geometry, bool $ignoreZeroPair = false): array {
		if (!is_array($geometry)) {
			return [null, null];
		}
		/** @var mixed $type */
		$type = $geometry['type'] ?? null;
		$coords = $geometry['coordinates'] ?? null;
		if (!is_array($coords)) {
			return [null, null];
		}
		if ($type === 'Point' && count($coords) >= 2) {
			return self::pairCoords($coords[1], $coords[0], $ignoreZeroPair);
		}
		if ($type === 'MultiPoint' && isset($coords[0]) && is_array($coords[0]) && count($coords[0]) >= 2) {
			return self::pairCoords($coords[0][1], $coords[0][0], $ignoreZeroPair);
		}
		if ($type === 'Polygon' && isset($coords[0]) && is_array($coords[0])) {
			return self::centroidOfRing($coords[0], $ignoreZeroPair);
		}
		if ($type === 'MultiPolygon' && isset($coords[0][0]) && is_array($coords[0][0])) {
			return self::centroidOfRing($coords[0][0], $ignoreZeroPair);
		}
		return [null, null];
	}

	/**
	 * @param array<array-key, mixed> $ring
	 * @return array{?float, ?float}
	 */
	private static function centroidOfRing(array $ring, bool $ignoreZeroPair = false): array {
		// The last point of a ring repeats the first one: counted twice, it would pull the centre.
		if (count($ring) > 1 && ($ring[array_key_first($ring)] ?? null) === ($ring[array_key_last($ring)] ?? null)) {
			array_pop($ring);
		}
		$sumLat = 0.0;
		$sumLon = 0.0;
		$count = 0;
		/** @var mixed $pt */
		foreach ($ring as $pt) {
			if (!is_array($pt) || count($pt) < 2) {
				continue;
			}
			[$lat, $lon] = self::pairCoords($pt[1], $pt[0], $ignoreZeroPair);
			if ($lat !== null && $lon !== null) {
				$sumLat += $lat;
				$sumLon += $lon;
				$count++;
			}
		}
		return $count > 0 ? self::pairCoords($sumLat / $count, $sumLon / $count, $ignoreZeroPair) : [null, null];
	}

	/**
	 * @param non-empty-string $xml
	 * @return array{format: 'kml'|'gpx', places: list<ParsedPlace>, skippedInvalid: int, skippedFiles: list<string>}
	 * @throws ValidationFailed
	 */
	private static function parseXml(string $xml): array {
		if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
			throw new ValidationFailed(['content' => 'XML document type declarations are not allowed']);
		}
		$previous = libxml_use_internal_errors(true);
		libxml_clear_errors();
		$dom = new \DOMDocument();
		$loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOCDATA);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);
		if (!$loaded || $dom->documentElement === null) {
			throw new ValidationFailed(['content' => 'Not a valid KML or GPX file']);
		}

		$root = strtolower((string)$dom->documentElement->localName);
		if ($root === 'kml') {
			return self::parseKml($dom);
		}
		if ($root === 'gpx') {
			return self::parseGpx($dom);
		}
		throw new ValidationFailed(['content' => 'Unsupported XML format; expected KML or GPX']);
	}

	/**
	 * @return array{format: 'kml', places: list<ParsedPlace>, skippedInvalid: int, skippedFiles: list<string>}
	 * @throws ValidationFailed
	 */
	private static function parseKml(\DOMDocument $dom): array {
		$nodes = $dom->getElementsByTagNameNS('*', 'Placemark');
		if ($nodes->length === 0) {
			$nodes = $dom->getElementsByTagName('Placemark');
		}

		$places = [];
		$skipped = 0;
		foreach ($nodes as $node) {
			if (!$node instanceof \DOMElement) {
				continue;
			}
			$extended = self::kmlExtendedData($node);
			$name = self::childText($node, 'name') ?? self::firstString([$extended['name'] ?? null, $extended['title'] ?? null]);
			$address = self::childText($node, 'address') ?? self::firstString([$extended['address'] ?? null, $extended['location'] ?? null]);
			if ($name === null) {
				$name = $address;
			}
			if ($name === null) {
				$skipped++;
				continue;
			}
			$rawDesc = self::childText($node, 'description');
			$description = $rawDesc !== null ? self::stripHtml($rawDesc) : null;
			$position = self::kmlPosition($node);
			if ($position === null) {
				$skipped++;
				continue;
			}
			[$lat, $lon] = $position;
			$link = self::firstUrl([
				$extended['url'] ?? null,
				$extended['link'] ?? null,
				$extended['website'] ?? null,
				$extended['google_maps_url'] ?? null,
			]);
			$tags = self::extractTags($extended['tags'] ?? null);

			$parsed = self::normalizePlace([
				'name' => $name,
				'description' => $description,
				'latitude' => $lat,
				'longitude' => $lon,
				'locationText' => $address,
				'category' => $extended['category'] ?? null,
				'status' => $extended['status'] ?? null,
				'rating' => $extended['rating'] ?? null,
				'link' => $link,
				'tags' => $tags,
			]);
			if ($parsed === null) {
				$skipped++;
				continue;
			}
			$places[] = $parsed;
			if (count($places) > self::MAX_PLACES) {
				throw new ValidationFailed(['content' => self::TOO_MANY_PLACES]);
			}
		}

		if ($places === []) {
			throw new ValidationFailed(['content' => 'No placemarks found in this KML file']);
		}
		return ['format' => 'kml', 'places' => $places, 'skippedInvalid' => $skipped, 'skippedFiles' => []];
	}

	/**
	 * Where a placemark is: its point or, for an area, the centre of its outline.
	 *
	 * @return ?array{?float, ?float} `[null, null]` without coordinates, null when it is only a route
	 */
	private static function kmlPosition(\DOMElement $placemark): ?array {
		foreach (self::kmlTuples($placemark, 'Point') as $tuple) {
			[$lat, $lon] = self::pairCoords($tuple[1], $tuple[0]);
			if ($lat !== null && $lon !== null) {
				return [$lat, $lon];
			}
		}
		$outline = self::kmlTuples($placemark, 'outerBoundaryIs');
		if ($outline !== []) {
			return self::centroidOfRing($outline);
		}
		return self::kmlTuples($placemark, 'LineString') === [] ? [null, null] : null;
	}

	/**
	 * @return list<array{string, string}> longitude and latitude of each point of the first
	 *                                     geometry `$tag` of the placemark
	 */
	private static function kmlTuples(\DOMElement $placemark, string $tag): array {
		$geometry = $placemark->getElementsByTagNameNS('*', $tag)->item(0) ?? $placemark->getElementsByTagName($tag)->item(0);
		if (!$geometry instanceof \DOMElement) {
			return [];
		}
		$tuples = [];
		$parts = preg_split('/\s+/', trim($geometry->textContent), -1, PREG_SPLIT_NO_EMPTY);
		foreach ($parts === false ? [] : $parts as $part) {
			$numbers = explode(',', $part);
			if (isset($numbers[1])) {
				$tuples[] = [$numbers[0], $numbers[1]];
			}
		}
		return $tuples;
	}

	/** @return array<string, string> lowercase key => trimmed text */
	private static function kmlExtendedData(\DOMElement $placemark): array {
		$data = [];
		$nodes = $placemark->getElementsByTagNameNS('*', 'Data');
		if ($nodes->length === 0) {
			$nodes = $placemark->getElementsByTagName('Data');
		}
		foreach ($nodes as $node) {
			if (!$node instanceof \DOMElement) {
				continue;
			}
			$key = strtolower(trim($node->getAttribute('name')));
			$value = self::childText($node, 'value');
			if ($key !== '' && $value !== null) {
				$data[$key] = $value;
			}
		}
		$simpleNodes = $placemark->getElementsByTagNameNS('*', 'SimpleData');
		if ($simpleNodes->length === 0) {
			$simpleNodes = $placemark->getElementsByTagName('SimpleData');
		}
		foreach ($simpleNodes as $node) {
			if (!$node instanceof \DOMElement) {
				continue;
			}
			$key = strtolower(trim($node->getAttribute('name')));
			$value = trim($node->textContent);
			if ($key !== '' && $value !== '' && !isset($data[$key])) {
				$data[$key] = $value;
			}
		}
		return $data;
	}

	/**
	 * @return array{format: 'gpx', places: list<ParsedPlace>, skippedInvalid: int, skippedFiles: list<string>}
	 * @throws ValidationFailed
	 */
	private static function parseGpx(\DOMDocument $dom): array {
		$nodes = $dom->getElementsByTagNameNS('*', 'wpt');
		if ($nodes->length === 0) {
			$nodes = $dom->getElementsByTagName('wpt');
		}

		$places = [];
		$skipped = 0;
		foreach ($nodes as $node) {
			if (!$node instanceof \DOMElement) {
				continue;
			}
			[$lat, $lon] = self::pairCoords($node->getAttribute('lat'), $node->getAttribute('lon'));
			$name = self::childText($node, 'name');
			if ($name === null) {
				$skipped++;
				continue;
			}
			$description = self::childText($node, 'desc') ?? self::childText($node, 'cmt');
			$link = null;
			foreach ($node->childNodes as $child) {
				if ($child instanceof \DOMElement && $child->localName === 'link') {
					$link = UrlField::validOrNull(trim($child->getAttribute('href')));
					if ($link !== null) {
						break;
					}
				}
			}
			$parsed = self::normalizePlace([
				'name' => $name,
				'description' => $description,
				'latitude' => $lat,
				'longitude' => $lon,
				'locationText' => null,
				'category' => null,
				'status' => null,
				'rating' => null,
				'link' => $link,
				'tags' => [],
			]);
			if ($parsed === null) {
				$skipped++;
				continue;
			}
			$places[] = $parsed;
			if (count($places) > self::MAX_PLACES) {
				throw new ValidationFailed(['content' => self::TOO_MANY_PLACES]);
			}
		}

		if ($places === []) {
			throw new ValidationFailed(['content' => 'No waypoints found in this GPX file']);
		}
		return ['format' => 'gpx', 'places' => $places, 'skippedInvalid' => $skipped, 'skippedFiles' => []];
	}

	/**
	 * @return array{format: 'csv', places: list<ParsedPlace>, skippedInvalid: int, skippedFiles: list<string>}
	 * @throws ValidationFailed
	 */
	private static function parseCsv(string $csv): array {
		$stream = fopen('php://temp', 'r+b');
		if ($stream === false) {
			throw new ValidationFailed(['content' => 'Could not read CSV content']);
		}
		try {
			fwrite($stream, $csv);
			rewind($stream);

			// Google Takeout saved-list CSVs may start with a list title or blank line before the
			// actual header row (`Title,Note,URL,Tags,Comment`). Inspect up to the first 5 non-empty lines.
			$delimiter = null;
			$headers = null;
			$scannedNonEmpty = 0;
			while ($scannedNonEmpty < 5 && ($lineStart = ftell($stream)) !== false && ($line = fgets($stream)) !== false) {
				if (trim($line) === '') {
					continue;
				}
				$scannedNonEmpty++;
				$candidateDelimiter = self::detectCsvDelimiter($line);
				fseek($stream, $lineStart);
				$rawHeaders = fgetcsv($stream, 0, $candidateDelimiter, '"', '');
				if ($rawHeaders === false || $rawHeaders === [null]) {
					continue;
				}
				$normalizedHeaders = array_map(
					static fn (?string $h): string => self::normalizeHeader((string)$h),
					$rawHeaders,
				);
				if (self::hasRecognizedCsvHeader($normalizedHeaders)) {
					$delimiter = $candidateDelimiter;
					$headers = $normalizedHeaders;
					break;
				}
			}
			if ($delimiter === null || $headers === null) {
				throw new ValidationFailed(['content' => 'Unrecognized file format; expected GeoJSON, KML, GPX or CSV with a name/title column']);
			}

			$places = [];
			$skipped = 0;
			while (($row = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
				if (trim(implode('', array_map(strval(...), $row))) === '') {
					continue;
				}
				$assoc = [];
				foreach ($headers as $idx => $col) {
					if ($col !== '' && isset($row[$idx])) {
						$assoc[$col] = trim($row[$idx]);
					}
				}
				$parsed = self::parseCsvRow($assoc);
				if ($parsed === null) {
					$skipped++;
					continue;
				}
				$places[] = $parsed;
				if (count($places) > self::MAX_PLACES) {
					throw new ValidationFailed(['content' => self::TOO_MANY_PLACES]);
				}
			}

			if ($places === []) {
				throw new ValidationFailed(['content' => 'No valid places found in this CSV file']);
			}
			return ['format' => 'csv', 'places' => $places, 'skippedInvalid' => $skipped, 'skippedFiles' => []];
		} finally {
			fclose($stream);
		}
	}

	/**
	 * Counts candidate delimiters outside double-quoted CSV fields so quoted commas in a header
	 * like `"Name, full";Lat;Lon` do not mis-detect `,` over `;`.
	 */
	private static function detectCsvDelimiter(string $headerLine): string {
		$counts = [',' => 0, ';' => 0, "\t" => 0];
		$inQuotes = false;
		$len = strlen($headerLine);
		for ($i = 0; $i < $len; $i++) {
			$ch = $headerLine[$i];
			if ($ch === '"') {
				if ($inQuotes && $i + 1 < $len && $headerLine[$i + 1] === '"') {
					$i++;
					continue;
				}
				$inQuotes = !$inQuotes;
			} elseif (!$inQuotes && isset($counts[$ch])) {
				$counts[$ch]++;
			}
		}
		arsort($counts);
		$best = array_key_first($counts);
		return $counts[$best] > 0 ? $best : ',';
	}

	private static function normalizeHeader(string $raw): string {
		$clean = mb_strtolower(trim($raw));
		$clean = strtr($clean, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']);
		return (string)preg_replace('/[\s-]+/', '_', $clean);
	}

	/** Spreadsheets in Spanish, German, French… write `40,4168`. */
	private static function withDecimalPoint(?string $number): ?string {
		return $number === null ? null : preg_replace('/^([+-]?\d+),(\d+)$/', '$1.$2', $number);
	}

	/** @param list<string> $headers */
	private static function hasRecognizedCsvHeader(array $headers): bool {
		foreach ($headers as $h) {
			if (in_array($h, [
				'name',
				'title',
				'place',
				'nombre',
				'titulo',
				'lugar',
				'sitio',
				'titulo_del_lugar',
				'nombre_del_lugar',
				'place_name',
				'business_name',
				'titel',
				'titre',
				'titolo',
				'nom',
			], true)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<string, string> $row
	 * @return ?ParsedPlace
	 */
	private static function parseCsvRow(array $row): ?array {
		$address = self::firstString([
			$row['address'] ?? null,
			$row['location'] ?? null,
			$row['locationtext'] ?? null,
			$row['location_text'] ?? null,
			$row['direccion'] ?? null,
			$row['ubicacion'] ?? null,
		]);
		$name = self::firstString([
			$row['title'] ?? null,
			$row['name'] ?? null,
			$row['place'] ?? null,
			$row['nombre'] ?? null,
			$row['titulo'] ?? null,
			$row['lugar'] ?? null,
			$row['sitio'] ?? null,
			$row['titulo_del_lugar'] ?? null,
			$row['nombre_del_lugar'] ?? null,
			$row['place_name'] ?? null,
			$row['business_name'] ?? null,
			$row['titel'] ?? null,
			$row['titre'] ?? null,
			$row['titolo'] ?? null,
			$row['nom'] ?? null,
			$address,
		]);
		if ($name === null) {
			return null;
		}
		$link = self::firstUrl([
			$row['url'] ?? null,
			$row['link'] ?? null,
			$row['website'] ?? null,
			$row['google_maps_url'] ?? null,
			$row['enlace'] ?? null,
		]);
		[$lat, $lon] = self::pairCoords(
			self::withDecimalPoint($row['latitude'] ?? $row['lat'] ?? $row['latitud'] ?? null),
			self::withDecimalPoint($row['longitude'] ?? $row['lon'] ?? $row['lng'] ?? $row['longitud'] ?? null),
		);
		if ($lat === null && $link !== null) {
			[$lat, $lon] = self::coordsFromUrl($link);
		}
		$descriptionParts = [];
		foreach (['description', 'descripcion', 'note', 'notes', 'nota', 'notas', 'comment', 'comentario'] as $key) {
			$val = self::firstString([$row[$key] ?? null]);
			if ($val !== null && !in_array($val, $descriptionParts, true)) {
				$descriptionParts[] = $val;
			}
		}
		$description = $descriptionParts === [] ? null : implode("\n", $descriptionParts);

		return self::normalizePlace([
			'name' => $name,
			'description' => $description,
			'latitude' => $lat,
			'longitude' => $lon,
			'locationText' => $address,
			'category' => $row['category'] ?? $row['categoria'] ?? null,
			'status' => $row['status'] ?? $row['estado'] ?? null,
			'rating' => $row['rating'] ?? $row['valoracion'] ?? null,
			'link' => $link,
			'tags' => self::extractTags($row['tags'] ?? $row['tag'] ?? $row['etiquetas'] ?? null),
		]);
	}

	/**
	 * @param array{
	 *     name: string,
	 *     description: ?string,
	 *     latitude: ?float,
	 *     longitude: ?float,
	 *     locationText: ?string,
	 *     category: mixed,
	 *     status: mixed,
	 *     rating: mixed,
	 *     link: ?string,
	 *     tags: list<string>,
	 * } $raw
	 * @return ?ParsedPlace
	 */
	private static function normalizePlace(array $raw): ?array {
		$name = trim($raw['name']);
		if ($name === '') {
			return null;
		}
		if (mb_strlen($name) > self::MAX_NAME_LENGTH) {
			$name = mb_substr($name, 0, self::MAX_NAME_LENGTH);
		}

		$description = $raw['description'] !== null ? trim($raw['description']) : null;
		if ($description === '') {
			$description = null;
		} elseif ($description !== null && mb_strlen($description) > PlaceValidator::MAX_DESCRIPTION_LENGTH) {
			$description = mb_substr($description, 0, PlaceValidator::MAX_DESCRIPTION_LENGTH);
		}

		$locationText = $raw['locationText'] !== null ? trim($raw['locationText']) : null;
		if ($locationText === '') {
			$locationText = null;
		} elseif ($locationText !== null && mb_strlen($locationText) > PlaceValidator::MAX_LOCATION_TEXT_LENGTH) {
			$locationText = mb_substr($locationText, 0, PlaceValidator::MAX_LOCATION_TEXT_LENGTH);
		}

		$category = null;
		if (is_string($raw['category'])) {
			$cat = strtolower(trim($raw['category']));
			if (in_array($cat, PlaceValidator::CATEGORIES, true)) {
				$category = $cat;
			}
		}

		$status = null;
		if (is_string($raw['status'])) {
			$st = strtolower(trim($raw['status']));
			if (in_array($st, PlaceValidator::STATUSES, true)) {
				$status = $st;
			}
		}

		$rating = null;
		if (is_int($raw['rating']) || (is_string($raw['rating']) && ctype_digit(trim($raw['rating'])))) {
			$r = (int)$raw['rating'];
			if ($r >= PlaceValidator::MIN_RATING && $r <= PlaceValidator::MAX_RATING) {
				$rating = $r;
			}
		}

		return [
			'name' => $name,
			'description' => $description,
			'latitude' => $raw['latitude'],
			'longitude' => $raw['longitude'],
			'locationText' => $locationText,
			'category' => $category,
			'status' => $status,
			'rating' => $rating,
			'link' => $raw['link'],
			'tags' => $raw['tags'],
		];
	}

	/**
	 * @return array{?float, ?float}
	 */
	private static function pairCoords(mixed $rawLat, mixed $rawLon, bool $ignoreZeroPair = false): array {
		if (!is_int($rawLat) && !is_float($rawLat) && !(is_string($rawLat) && is_numeric(trim($rawLat)))) {
			return [null, null];
		}
		if (!is_int($rawLon) && !is_float($rawLon) && !(is_string($rawLon) && is_numeric(trim($rawLon)))) {
			return [null, null];
		}
		$lat = round((float)$rawLat, PlaceValidator::COORDINATE_DECIMALS);
		$lon = round((float)$rawLon, PlaceValidator::COORDINATE_DECIMALS);
		if (!is_finite($lat) || !is_finite($lon) || abs($lat) > PlaceValidator::MAX_LATITUDE || abs($lon) > PlaceValidator::MAX_LONGITUDE) {
			return [null, null];
		}
		// Google Takeout uses [0, 0] as a placeholder for saved entries without coordinates.
		if ($ignoreZeroPair && $lat === 0.0 && $lon === 0.0) {
			return [null, null];
		}
		return [$lat, $lon];
	}

	/**
	 * Extracts explicit coordinates embedded in a Google Maps or geo URL (`!3d<lat>!4d<lon>` pin
	 * coordinates first, then `@lat,lon` viewport or `?q=lat,lon`). Never invents coordinates
	 * from opaque FTID/S2 cell tokens (`!1s0x...:0x...`).
	 *
	 * @return array{?float, ?float}
	 */
	private static function coordsFromUrl(string $url): array {
		if (preg_match('/!3d(-?\d{1,2}(?:\.\d+)?)!4d(-?\d{1,3}(?:\.\d+)?)/', $url, $m) === 1) {
			return self::pairCoords($m[1], $m[2]);
		}
		if (preg_match('/@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/', $url, $m) === 1) {
			return self::pairCoords($m[1], $m[2]);
		}
		if (preg_match('/[?&](?:q|ll|query)=(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/', $url, $m) === 1) {
			return self::pairCoords($m[1], $m[2]);
		}
		return [null, null];
	}

	/** @param list<mixed> $candidates */
	private static function firstString(array $candidates): ?string {
		/** @var mixed $candidate */
		foreach ($candidates as $candidate) {
			if (is_string($candidate)) {
				$trimmed = trim($candidate);
				if ($trimmed !== '') {
					return $trimmed;
				}
			}
		}
		return null;
	}

	/** @param list<mixed> $candidates */
	private static function firstUrl(array $candidates): ?string {
		foreach ($candidates as $candidate) {
			if (!is_string($candidate)) {
				continue;
			}
			$valid = UrlField::validOrNull(trim($candidate));
			if ($valid !== null) {
				return $valid;
			}
		}
		return null;
	}

	/** @return list<string> */
	private static function extractTags(mixed $raw): array {
		$items = [];
		if (is_array($raw)) {
			/** @var mixed $entry */
			foreach ($raw as $entry) {
				if (is_string($entry)) {
					$items[] = $entry;
				}
			}
		} elseif (is_string($raw) && trim($raw) !== '') {
			$split = preg_split('/[,;|]+/', $raw);
			if ($split !== false) {
				$items = $split;
			}
		}
		$tags = [];
		$seen = [];
		foreach ($items as $item) {
			$tag = trim($item);
			if ($tag === '' || mb_strlen($tag) > PlaceValidator::MAX_TAG_LENGTH) {
				continue;
			}
			$key = mb_strtolower($tag);
			if (!isset($seen[$key])) {
				$seen[$key] = true;
				$tags[] = $tag;
				if (count($tags) >= PlaceValidator::MAX_TAGS) {
					break;
				}
			}
		}
		return $tags;
	}

	private static function childText(\DOMElement $element, string $tag): ?string {
		foreach ($element->childNodes as $child) {
			if ($child instanceof \DOMElement && $child->localName === $tag) {
				$text = trim($child->textContent);
				return $text === '' ? null : $text;
			}
		}
		return null;
	}

	/**
	 * Parses a Google Maps Takeout `.zip` archive (combining `Saved Places.json` coordinates and
	 * addresses with `Saved/*.csv` notes, comments and list tags without duplicating entries) or
	 * a `.kmz` archive (`doc.kml`).
	 *
	 * @return array{format: 'kmz'|'takeout', places: list<ParsedPlace>, skippedInvalid: int, skippedFiles: list<string>}
	 * @throws ValidationFailed invalid, oversized, unsupported or empty archive
	 */
	public static function parseArchive(string $zipBytes, ?string $fileName = null): array {
		if ($zipBytes === '') {
			throw new ValidationFailed(['content' => 'Archive is empty']);
		}
		if (strlen($zipBytes) > self::MAX_ARCHIVE_BYTES) {
			throw new ValidationFailed(['content' => 'Archive is too large (maximum 10 MB)']);
		}
		if (!class_exists(\ZipArchive::class)) {
			throw new ValidationFailed(['content' => 'ZIP archives are not supported on this server']);
		}

		$tmp = tempnam(sys_get_temp_dir(), 'tripbook-imp-');
		if ($tmp === false) {
			throw new ValidationFailed(['content' => 'Could not inspect archive']);
		}
		try {
			if (file_put_contents($tmp, $zipBytes) === false) {
				throw new ValidationFailed(['content' => 'Could not inspect archive']);
			}
			$zip = new \ZipArchive();
			if ($zip->open($tmp, \ZipArchive::RDONLY) !== true) {
				throw new ValidationFailed(['content' => 'Not a valid ZIP or KMZ archive']);
			}
			try {
				return self::extractFromZip($zip, $fileName);
			} finally {
				$zip->close();
			}
		} finally {
			@unlink($tmp);
		}
	}

	/**
	 * @return array{format: 'kmz'|'takeout', places: list<ParsedPlace>, skippedInvalid: int, skippedFiles: list<string>}
	 * @throws ValidationFailed
	 */
	private static function extractFromZip(\ZipArchive $zip, ?string $fileName): array {
		/** @var list<array{name: string, content: string}> $jsonEntries */
		$jsonEntries = [];
		/** @var list<array{name: string, content: string}> $csvEntries */
		$csvEntries = [];
		/** @var list<array{name: string, content: string}> $kmlEntries */
		$kmlEntries = [];
		/** @var list<array{name: string, content: string}> $gpxEntries */
		$gpxEntries = [];
		/** @var list<string> $skippedFiles */
		$skippedFiles = [];

		if ($zip->numFiles > self::MAX_ARCHIVE_ENTRIES) {
			throw new ValidationFailed(['content' => 'Archive contains too many entries (maximum ' . self::MAX_ARCHIVE_ENTRIES . ')']);
		}

		$totalUncompressed = 0;
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$stat = $zip->statIndex($i);
			if (!is_array($stat)) {
				continue;
			}
			$entryName = (string)$stat['name'];
			if (
				str_ends_with($entryName, '/')
				|| str_starts_with($entryName, '__MACOSX/')
				|| str_contains($entryName, '../')
				|| str_contains($entryName, '..\\')
			) {
				continue;
			}
			$ext = strtolower(pathinfo($entryName, PATHINFO_EXTENSION));
			if (!in_array($ext, ['json', 'geojson', 'csv', 'kml', 'gpx'], true)) {
				continue;
			}
			if (self::isIgnoredArchivePath($entryName)) {
				continue;
			}
			$declaredSize = (int)$stat['size'];
			if ($declaredSize <= 0) {
				continue;
			}
			if ($declaredSize > self::MAX_BYTES) {
				throw new ValidationFailed(['content' => 'Place file "' . basename($entryName) . '" inside the archive is too large (maximum 5 MB)']);
			}
			if ($totalUncompressed + $declaredSize > self::MAX_ARCHIVE_UNCOMPRESSED_TOTAL) {
				throw new ValidationFailed(['content' => 'Archive uncompressed content exceeds the 15 MB limit']);
			}
			$raw = $zip->getFromIndex($i);
			if (!is_string($raw)) {
				continue;
			}
			if (strlen($raw) > self::MAX_BYTES) {
				throw new ValidationFailed(['content' => 'Place file "' . basename($entryName) . '" inside the archive is too large (maximum 5 MB)']);
			}
			$totalUncompressed += strlen($raw);
			if ($totalUncompressed > self::MAX_ARCHIVE_UNCOMPRESSED_TOTAL) {
				throw new ValidationFailed(['content' => 'Archive uncompressed content exceeds the 15 MB limit']);
			}
			$decoded = self::decodeArchiveText($raw);
			match ($ext) {
				'json', 'geojson' => $jsonEntries[] = ['name' => $entryName, 'content' => $decoded],
				'csv' => $csvEntries[] = ['name' => $entryName, 'content' => $decoded],
				'kml' => $kmlEntries[] = ['name' => $entryName, 'content' => $decoded],
				'gpx' => $gpxEntries[] = ['name' => $entryName, 'content' => $decoded],
			};
		}

		// KMZ archive (or ZIP containing only KML): prefer doc.kml first.
		$isKmzExt = $fileName !== null && strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) === 'kmz';
		if ($kmlEntries !== [] && ($isKmzExt || ($jsonEntries === [] && $csvEntries === [] && $gpxEntries === []))) {
			$orderedKml = [
				...array_values(array_filter($kmlEntries, static fn (array $e): bool => strtolower(basename($e['name'])) === 'doc.kml')),
				...array_values(array_filter($kmlEntries, static fn (array $e): bool => strtolower(basename($e['name'])) !== 'doc.kml')),
			];
			$places = [];
			$skipped = 0;
			foreach ($orderedKml as $entry) {
				try {
					$parsed = self::parse($entry['content'], $entry['name']);
				} catch (ValidationFailed $e) {
					$skippedFiles = [...$skippedFiles, ...self::unreadFile($entry['name'], $e)];
					continue;
				}
				$skipped += $parsed['skippedInvalid'];
				foreach ($parsed['places'] as $place) {
					self::mergeArchivePlace($places, $place);
					if (count($places) > self::MAX_PLACES) {
						throw new ValidationFailed(['content' => self::TOO_MANY_PLACES]);
					}
				}
			}
			if ($places === []) {
				throw new ValidationFailed(['content' => 'No placemarks found in this KMZ archive']);
			}
			return ['format' => 'kmz', 'places' => $places, 'skippedInvalid' => $skipped, 'skippedFiles' => $skippedFiles];
		}

		/** @var list<ParsedPlace> $places */
		$places = [];
		$skipped = 0;

		// 1. Parse GeoJSON entries first (e.g. Saved Places.json) so coordinates & addresses lead.
		foreach ($jsonEntries as $entry) {
			try {
				$parsed = self::parse($entry['content'], $entry['name']);
			} catch (ValidationFailed $e) {
				// A full Google Takeout export has many JSON files that are not about places: skip
				// them without a word, but not a list of places that is too long.
				self::unreadFile($entry['name'], $e);
				continue;
			}
			$skipped += $parsed['skippedInvalid'];
			foreach ($parsed['places'] as $place) {
				self::mergeArchivePlace($places, $place);
				if (count($places) > self::MAX_PLACES) {
					throw new ValidationFailed(['content' => self::TOO_MANY_PLACES]);
				}
			}
		}

		// 2. Parse all CSV entries first so cross-CSV ambiguity (e.g. "Starbucks" in Madrid in one
		//    CSV and "Starbucks" in Barcelona in another CSV) is detected globally before merging.
		/** @var list<array{places: list<ParsedPlace>, listTag: ?string, isPlannedList: bool}> $csvBatches */
		$csvBatches = [];
		/** @var array<string, array<string, true>> $csvIdentitiesByName foldedName => set of distinct identity keys */
		$csvIdentitiesByName = [];
		$anonCounter = 0;
		foreach ($csvEntries as $entry) {
			try {
				$parsed = self::parse($entry['content'], $entry['name']);
			} catch (ValidationFailed $e) {
				$skippedFiles = [...$skippedFiles, ...self::unreadFile($entry['name'], $e)];
				continue;
			}
			$skipped += $parsed['skippedInvalid'];
			$listName = trim(pathinfo($entry['name'], PATHINFO_FILENAME));
			$listTag = ($listName !== '' && mb_strlen($listName) <= PlaceValidator::MAX_TAG_LENGTH) ? $listName : null;
			$isPlannedList = $listTag !== null && in_array(SearchText::fold($listTag), self::PLANNED_LIST_NAMES, true);

			foreach ($parsed['places'] as $place) {
				$nameKey = self::foldedName($place['name']);
				$cid = self::googleMapsCid($place['link']);
				$url = self::canonicalUrl($place['link']);
				if ($cid !== null) {
					$identityKey = 'cid:' . $cid;
				} elseif ($url !== null) {
					$identityKey = 'url:' . $url;
				} elseif ($place['latitude'] !== null && $place['longitude'] !== null) {
					$identityKey = sprintf('geo:%.4f,%.4f', $place['latitude'], $place['longitude']);
				} else {
					$anonCounter++;
					$identityKey = 'anon:' . $anonCounter;
				}
				$csvIdentitiesByName[$nameKey][$identityKey] = true;
			}

			$csvBatches[] = [
				'places' => $parsed['places'],
				'listTag' => $listTag,
				'isPlannedList' => $isPlannedList,
			];
		}

		foreach ($csvBatches as $batch) {
			foreach ($batch['places'] as $place) {
				if ($batch['listTag'] !== null) {
					$place['tags'] = self::mergeTagLists($place['tags'], [$batch['listTag']]);
				}
				if ($place['status'] === null && $batch['isPlannedList']) {
					$place['status'] = PlaceValidator::STATUS_PLANNED;
				}
				$nameKey = self::foldedName($place['name']);
				$allowNameFallback = count($csvIdentitiesByName[$nameKey] ?? []) === 1;
				self::mergeArchivePlace($places, $place, $allowNameFallback);
				if (count($places) > self::MAX_PLACES) {
					throw new ValidationFailed(['content' => self::TOO_MANY_PLACES]);
				}
			}
		}

		// 3. Any KML/GPX files also present in a general ZIP.
		foreach ([...$kmlEntries, ...$gpxEntries] as $entry) {
			try {
				$parsed = self::parse($entry['content'], $entry['name']);
			} catch (ValidationFailed $e) {
				$skippedFiles = [...$skippedFiles, ...self::unreadFile($entry['name'], $e)];
				continue;
			}
			$skipped += $parsed['skippedInvalid'];
			foreach ($parsed['places'] as $place) {
				self::mergeArchivePlace($places, $place);
				if (count($places) > self::MAX_PLACES) {
					throw new ValidationFailed(['content' => self::TOO_MANY_PLACES]);
				}
			}
		}

		if ($places === []) {
			throw new ValidationFailed(['content' => 'No saved places found in this archive']);
		}
		return ['format' => 'takeout', 'places' => $places, 'skippedInvalid' => $skipped, 'skippedFiles' => $skippedFiles];
	}

	/**
	 * The name of an archive entry that could not be read, for the user to know, or nothing when
	 * the entry is just an empty list.
	 *
	 * @return list<string>
	 * @throws ValidationFailed the entry has too many places: leaving them out would lose them silently
	 */
	private static function unreadFile(string $entryName, ValidationFailed $reason): array {
		$message = $reason->errors['content'] ?? '';
		if ($message === self::TOO_MANY_PLACES) {
			throw $reason;
		}
		return in_array($message, self::NOTHING_IN_FILE, true) ? [] : [basename($entryName)];
	}

	/**
	 * Merges `$incoming` into an existing place in `$places` when there is a strong match
	 * (same Google Maps CID, canonical URL, or folded name within 150m when both carry
	 * coordinates). When falling back to folded-name matching because at least one side lacks
	 * coordinates, it only merges automatically if there is a single unambiguous match.
	 *
	 * @param list<ParsedPlace> $places
	 * @param ParsedPlace $incoming
	 */
	private static function mergeArchivePlace(array &$places, array $incoming, bool $allowNameFallback = true): void {
		$incomingCid = self::googleMapsCid($incoming['link']);
		$incomingUrl = self::canonicalUrl($incoming['link']);
		$incomingName = self::foldedName($incoming['name']);

		// 1. Strong, unambiguous matches first (CID, canonical URL, or same name + nearby coords).
		foreach ($places as $idx => $existing) {
			if (self::isStrongArchiveMatch($existing, $incoming, $incomingCid, $incomingUrl, $incomingName)) {
				$places[$idx] = self::combinePlaces($existing, $incoming);
				return;
			}
		}

		// 2. Name-only fallback when at least one side lacks coordinates: merge ONLY if unique
		//    and the two entries do not have conflicting URLs.
		if ($allowNameFallback) {
			$nameCandidates = [];
			foreach ($places as $idx => $existing) {
				if (self::foldedName($existing['name']) !== $incomingName) {
					continue;
				}
				if (self::hasConflictingUrls($existing['link'], $incoming['link'])) {
					continue;
				}
				$hasBothCoords = $existing['latitude'] !== null && $existing['longitude'] !== null
					&& $incoming['latitude'] !== null && $incoming['longitude'] !== null;
				if ($hasBothCoords) {
					// Both had coords and were farther than MERGE_NAME_RADIUS_M (failed step 1):
					// distinct locations sharing a name (e.g. two Starbucks branches).
					continue;
				}
				$nameCandidates[] = $idx;
			}
			if (count($nameCandidates) === 1) {
				$targetIdx = $nameCandidates[0];
				$places[$targetIdx] = self::combinePlaces($places[$targetIdx], $incoming);
				return;
			}
		}

		$places[] = $incoming;
	}

	/**
	 * Whether two non-empty URLs identify different places and therefore forbid a name-only merge.
	 *
	 * Google Takeout represents the same place as `maps.google.com/?cid=...` in `Saved Places.json`
	 * and `google.com/maps/place/...` in `Saved/*.csv`, so a CID URL vs a non-CID Google Maps URL
	 * is treated as non-conflicting (still subject to unique-name checks). Any other pair of
	 * differing URLs (different CIDs, two distinct `/maps/place/...` URLs, or distinct websites)
	 * is treated as conflicting.
	 */
	private static function hasConflictingUrls(?string $a, ?string $b): bool {
		$canonA = self::canonicalUrl($a);
		$canonB = self::canonicalUrl($b);
		if ($canonA === null || $canonB === null || $canonA === $canonB) {
			return false;
		}
		$cidA = self::googleMapsCid($a);
		$cidB = self::googleMapsCid($b);
		if ($cidA !== null && $cidB !== null) {
			return $cidA !== $cidB;
		}
		if (($cidA !== null && self::isGoogleMapsUrl($b)) || ($cidB !== null && self::isGoogleMapsUrl($a))) {
			return false;
		}
		return true;
	}

	private static function isGoogleMapsUrl(?string $url): bool {
		if ($url === null) {
			return false;
		}
		$host = parse_url($url, PHP_URL_HOST);
		if (!is_string($host)) {
			return false;
		}
		$host = strtolower($host);
		$path = strtolower((string)parse_url($url, PHP_URL_PATH));
		if ($host === 'maps.google.com' || $host === 'maps.app.goo.gl') {
			return true;
		}
		return ($host === 'google.com' || str_ends_with($host, '.google.com')) && str_starts_with($path, '/maps');
	}

	/**
	 * @param ParsedPlace $existing
	 * @param ParsedPlace $incoming
	 */
	private static function isStrongArchiveMatch(
		array $existing,
		array $incoming,
		?string $incomingCid,
		?string $incomingUrl,
		string $incomingName,
	): bool {
		if ($incomingCid !== null && $incomingCid === self::googleMapsCid($existing['link'])) {
			return true;
		}
		if ($incomingUrl !== null && $incomingUrl === self::canonicalUrl($existing['link'])) {
			return true;
		}
		if ($incomingName !== self::foldedName($existing['name'])) {
			return false;
		}
		$hasBothCoords = $existing['latitude'] !== null && $existing['longitude'] !== null
			&& $incoming['latitude'] !== null && $incoming['longitude'] !== null;
		return $hasBothCoords
			&& Distance::metres($existing['latitude'], $existing['longitude'], $incoming['latitude'], $incoming['longitude']) <= self::MERGE_NAME_RADIUS_M;
	}

	/**
	 * Decodes UTF-16 (with BOM) or Windows-1252 text extracted from a ZIP archive into UTF-8 so
	 * spreadsheets and localized CSVs inside archives work the same as standalone files.
	 */
	private static function decodeArchiveText(string $raw): string {
		if (str_starts_with($raw, "\xFF\xFE")) {
			return mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
		}
		if (str_starts_with($raw, "\xFE\xFF")) {
			return mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
		}
		if (mb_check_encoding($raw, 'UTF-8')) {
			return $raw;
		}
		return mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
	}

	/**
	 * Non-place Takeout subtrees (Location History, Timeline, Activity, Photos, in English or
	 * Spanish) that can contain huge JSON files unrelated to saved places and should be skipped
	 * without failing the import.
	 */
	private static function isIgnoredArchivePath(string $entryName): bool {
		$normalized = SearchText::fold(str_replace('\\', '/', $entryName));
		return preg_match('#(?:^|/)(?:location history|semantic location history|timeline|my activity|google photos|photos|historial de ubicaciones|historial de ubicaciones semantico|cronologia|mi actividad|google fotos|fotos)(?:/|$)#', $normalized) === 1
			|| basename($normalized) === 'records.json'
			|| basename($normalized) === 'settings.json';
	}

	/**
	 * @param ParsedPlace $base
	 * @param ParsedPlace $extra
	 * @return ParsedPlace
	 */
	private static function combinePlaces(array $base, array $extra): array {
		$lat = $base['latitude'] ?? $extra['latitude'];
		$lon = $base['longitude'] ?? $extra['longitude'];
		if ($lat === null || $lon === null) {
			$lat = null;
			$lon = null;
		}

		$desc = $base['description'];
		if ($extra['description'] !== null) {
			if ($desc === null) {
				$desc = $extra['description'];
			} elseif (!str_contains(SearchText::fold($desc), SearchText::fold($extra['description']))) {
				$desc = mb_substr($desc . "\n" . $extra['description'], 0, PlaceValidator::MAX_DESCRIPTION_LENGTH);
			}
		}

		return [
			'name' => $base['name'],
			'description' => $desc,
			'latitude' => $lat,
			'longitude' => $lon,
			'locationText' => $base['locationText'] ?? $extra['locationText'],
			'category' => $base['category'] ?? $extra['category'],
			'status' => $base['status'] ?? $extra['status'],
			'rating' => $base['rating'] ?? $extra['rating'],
			'link' => $base['link'] ?? $extra['link'],
			'tags' => self::mergeTagLists($base['tags'], $extra['tags']),
		];
	}

	/**
	 * Extracts the canonical unsigned decimal Google Maps CID from `?cid=`, `?ludocid=`, or the
	 * 64-bit hex suffix of an FTID (`!1s0x<cell>:0x<hexCid>` or `ftid=0x<cell>:0x<hexCid>`), so
	 * `Saved Places.json` (`?cid=...`) and `Save(d)/*.csv` (`data=!4m...!1s0x...:0x...`) entries
	 * for the same place merge deterministically and inherit coordinates.
	 */
	private static function googleMapsCid(?string $url): ?string {
		if ($url === null) {
			return null;
		}
		if (preg_match('/[?&](?:cid|ludocid)=(\d+)/i', $url, $m) === 1) {
			$trimmed = ltrim($m[1], '0');
			return $trimmed === '' ? null : $trimmed;
		}
		if (preg_match('/(?:!1s|[?&]ftid=)0x[0-9a-f]+(?::|%3a)0x([0-9a-f]{1,16})(?![0-9a-f])/i', $url, $m) === 1) {
			$hex = ltrim(strtolower($m[1]), '0');
			return $hex === '' ? null : self::hexToUnsignedDecimal($hex);
		}
		return null;
	}

	/** Exact unsigned base-16 to base-10 conversion for 64-bit CIDs without float precision loss. */
	private static function hexToUnsignedDecimal(string $hex): string {
		$dec = '0';
		$len = strlen($hex);
		for ($i = 0; $i < $len; $i++) {
			$carry = (int)hexdec($hex[$i]);
			$next = '';
			for ($j = strlen($dec) - 1; $j >= 0; $j--) {
				$val = ((int)$dec[$j]) * 16 + $carry;
				$next = ($val % 10) . $next;
				$carry = intdiv($val, 10);
			}
			while ($carry > 0) {
				$next = ($carry % 10) . $next;
				$carry = intdiv($carry, 10);
			}
			$dec = $next;
		}
		return $dec;
	}

	private static function canonicalUrl(?string $url): ?string {
		if ($url === null) {
			return null;
		}
		$stripped = (string)preg_replace('#^https?://#i', '', trim($url));
		return rtrim($stripped, '/');
	}

	private static function foldedName(string $name): string {
		return trim((string)preg_replace('/\s+/u', ' ', SearchText::fold($name)));
	}

	/**
	 * @param list<string> $a
	 * @param list<string> $b
	 * @return list<string>
	 */
	private static function mergeTagLists(array $a, array $b): array {
		$merged = [];
		$seen = [];
		foreach ([...$a, ...$b] as $tag) {
			$clean = trim($tag);
			if ($clean === '' || mb_strlen($clean) > PlaceValidator::MAX_TAG_LENGTH) {
				continue;
			}
			$key = mb_strtolower($clean);
			if (!isset($seen[$key])) {
				$seen[$key] = true;
				$merged[] = $clean;
				if (count($merged) >= PlaceValidator::MAX_TAGS) {
					break;
				}
			}
		}
		return $merged;
	}

	private static function stripHtml(string $raw): ?string {
		$withBreaks = (string)preg_replace('/<(?:br|\/p|\/div|\/li)\b[^>]*>/i', "\n", $raw);
		$plain = html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$lines = array_values(array_filter(array_map('trim', explode("\n", $plain)), static fn (string $l): bool => $l !== ''));
		return $lines === [] ? null : implode("\n", $lines);
	}
}
