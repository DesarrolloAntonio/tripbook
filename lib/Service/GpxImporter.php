<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Exception\ValidationFailed;

/**
 * Parses waypoints (`<wpt>`) or route points (`<rtept>`) from a GPX 1.0/1.1 XML document
 * so they can be imported as ordered stops of a trip.
 */
final class GpxImporter {
	public const int MAX_BYTES = 2 * 1024 * 1024;
	public const int MAX_WAYPOINTS = 200;
	private const int MAX_NAME_LENGTH = 255;

	/**
	 * @return list<array{name: ?string, latitude: float, longitude: float, date: ?string, note: ?string}>
	 * @throws ValidationFailed invalid XML, unsupported content, or too many waypoints
	 */
	public static function parse(string $xml): array {
		$trimmed = trim($xml);
		if ($trimmed === '') {
			throw new ValidationFailed(['xml' => 'GPX content is empty']);
		}
		if (strlen($xml) > self::MAX_BYTES) {
			throw new ValidationFailed(['xml' => 'GPX file is too large']);
		}
		if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
			throw new ValidationFailed(['xml' => 'XML document type declarations are not allowed']);
		}

		$dom = self::loadDom($trimmed);
		$points = self::extractElements($dom, 'wpt');
		if ($points === []) {
			$points = self::extractElements($dom, 'rtept');
		}
		if ($points === []) {
			throw new ValidationFailed(['xml' => 'No waypoints found in this GPX file']);
		}
		if (count($points) > self::MAX_WAYPOINTS) {
			throw new ValidationFailed(['xml' => 'At most ' . self::MAX_WAYPOINTS . ' waypoints per import']);
		}
		return $points;
	}

	/**
	 * @param non-empty-string $xml
	 * @throws ValidationFailed
	 */
	private static function loadDom(string $xml): \DOMDocument {
		$previous = libxml_use_internal_errors(true);
		libxml_clear_errors();
		$dom = new \DOMDocument();
		$loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOCDATA);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);
		if (!$loaded || $dom->documentElement === null || strtolower((string)$dom->documentElement->localName) !== 'gpx') {
			throw new ValidationFailed(['xml' => 'Not a valid GPX file']);
		}
		return $dom;
	}

	/**
	 * @return list<array{name: ?string, latitude: float, longitude: float, date: ?string, note: ?string}>
	 * @throws ValidationFailed
	 */
	private static function extractElements(\DOMDocument $dom, string $tag): array {
		$nodes = $dom->getElementsByTagNameNS('*', $tag);
		if ($nodes->length === 0) {
			$nodes = $dom->getElementsByTagName($tag);
		}
		$waypoints = [];
		foreach ($nodes as $node) {
			if (!$node instanceof \DOMElement) {
				continue;
			}
			$latRaw = trim($node->getAttribute('lat'));
			$lonRaw = trim($node->getAttribute('lon'));
			if (!is_numeric($latRaw) || !is_numeric($lonRaw)) {
				throw new ValidationFailed(['xml' => 'Waypoint is missing valid coordinates']);
			}
			$lat = (float)$latRaw;
			$lon = (float)$lonRaw;
			if (!is_finite($lat) || !is_finite($lon) || $lat < -90.0 || $lat > 90.0 || $lon < -180.0 || $lon > 180.0) {
				throw new ValidationFailed(['xml' => 'Waypoint coordinates are out of range']);
			}
			$name = self::childText($node, 'name');
			if ($name !== null && mb_strlen($name) > self::MAX_NAME_LENGTH) {
				$name = mb_substr($name, 0, self::MAX_NAME_LENGTH);
			}
			$note = self::childText($node, 'desc') ?? self::childText($node, 'cmt');
			$date = self::parseDate(self::childText($node, 'time'));
			$waypoints[] = [
				'name' => $name,
				'latitude' => $lat,
				'longitude' => $lon,
				'date' => $date,
				'note' => $note,
			];
		}
		return $waypoints;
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

	private static function parseDate(?string $time): ?string {
		if ($time === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $time, $matches) !== 1) {
			return null;
		}
		$year = (int)$matches[1];
		$month = (int)$matches[2];
		$day = (int)$matches[3];
		return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
	}
}
