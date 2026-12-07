<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\ResponseDefinitions;

/**
 * Exports a trip's located stops (waypoints) and road route (track segments) as GPX 1.1 XML,
 * ready for OsmAnd, Organic Maps, Garmin, Komoot and other GPS apps.
 *
 * @psalm-import-type TripbookTripRoute from ResponseDefinitions
 */
final class GpxExporter {
	public const string CONTENT_TYPE = 'application/gpx+xml';
	private const string GPX_NS = 'http://www.topografix.com/GPX/1/1';

	/**
	 * Builds ordered GPX waypoints from located stop positions, stops and places.
	 *
	 * @param list<StopPosition> $positions
	 * @param list<Stop> $stops
	 * @param list<Place> $places
	 * @return list<array{name: string, lat: float, lon: float, desc: ?string}>
	 */
	public static function waypoints(array $positions, array $stops, array $places, bool $includeNotes = true): array {
		$stopsById = [];
		foreach ($stops as $stop) {
			$stopsById[$stop->id] = $stop;
		}
		$placesById = [];
		foreach ($places as $place) {
			$placesById[$place->id] = $place;
		}
		$waypoints = [];
		foreach ($positions as $index => $position) {
			$stop = $stopsById[$position->stopId] ?? null;
			$placeName = ($stop !== null && $stop->match === Stop::MATCH_CONFIRMED && $stop->placeId !== null)
				? ($placesById[$stop->placeId]->name ?? null)
				: null;
			$label = $stop?->name ?? $placeName ?? ('Stop ' . ($index + 1));
			$waypoints[] = [
				'name' => ($index + 1) . '. ' . $label,
				'lat' => $position->latitude,
				'lon' => $position->longitude,
				'desc' => $includeNotes ? $stop?->note : null,
			];
		}
		return $waypoints;
	}

	/**
	 * @param list<array{name: string, lat: float, lon: float, desc: ?string}> $waypoints
	 * @param TripbookTripRoute $route
	 */
	public static function build(string $tripName, ?string $tripNotes, array $waypoints, array $route): string {
		$xml = new \XMLWriter();
		$xml->openMemory();
		$xml->setIndent(true);
		$xml->startDocument('1.0', 'UTF-8');
		$xml->startElement('gpx');
		$xml->writeAttribute('version', '1.1');
		$xml->writeAttribute('creator', 'Tripbook');
		$xml->writeAttribute('xmlns', self::GPX_NS);

		$xml->startElement('metadata');
		$xml->writeElement('name', $tripName);
		if ($tripNotes !== null && trim($tripNotes) !== '') {
			$xml->writeElement('desc', $tripNotes);
		}
		$xml->endElement();

		foreach ($waypoints as $wpt) {
			$xml->startElement('wpt');
			$xml->writeAttribute('lat', self::coord($wpt['lat']));
			$xml->writeAttribute('lon', self::coord($wpt['lon']));
			$xml->writeElement('name', $wpt['name']);
			if ($wpt['desc'] !== null && trim($wpt['desc']) !== '') {
				$xml->writeElement('desc', $wpt['desc']);
			}
			$xml->endElement();
		}

		if ($route['segments'] !== []) {
			$xml->startElement('trk');
			$xml->writeElement('name', $tripName);
			foreach ($route['segments'] as $segment) {
				if ($segment['coordinates'] === []) {
					continue;
				}
				$xml->startElement('trkseg');
				foreach ($segment['coordinates'] as $point) {
					// GeoJSON is [lon, lat]; GPX is lat, lon.
					$xml->startElement('trkpt');
					$xml->writeAttribute('lat', self::coord($point[1]));
					$xml->writeAttribute('lon', self::coord($point[0]));
					$xml->endElement();
				}
				$xml->endElement();
			}
			$xml->endElement();
		}

		$xml->endElement();
		$xml->endDocument();
		return $xml->outputMemory();
	}

	/** Safe ASCII filename ending in `.gpx`. */
	public static function filename(string $tripName): string {
		$slug = strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $tripName), '-'));
		return ($slug === '' ? 'trip' : substr($slug, 0, 80)) . '.gpx';
	}

	private static function coord(float $value): string {
		return number_format($value, 6, '.', '');
	}
}
