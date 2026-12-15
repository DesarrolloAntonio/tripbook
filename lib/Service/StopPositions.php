<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\TripPhoto;

/**
 * Reads where and when the stops of a trip were from its photos, falling back to the stop's own
 * coordinates or a confirmed place's coordinates and the stop's own date for stops without located photos.
 */
final class StopPositions {
	public const string UNDATED = 'undated';

	/**
	 * @param list<TripPhoto> $photos the live photos of one trip
	 * @param ?string $day optional YYYY-MM-DD date (or `undated`) to keep only stops starting on that day
	 * @param list<Stop> $stops optional live stops of the trip, to include planned stops and manual ordering
	 * @param list<Place> $places optional live places of the user, to locate photo-less stops linked to a place
	 * @return list<StopPosition> the stops with a position, in their visit/planned order (undated ones last)
	 */
	public static function of(array $photos, ?string $day = null, array $stops = [], array $places = []): array {
		/** @var array<string, array{waypoints: list<array{float, float, ?int}>, first: ?string, day: ?string, position: ?int}> $byStop */
		$byStop = [];
		foreach (TripPhotos::inTheOrderTaken($photos) as $photo) {
			if ($photo->stopId === null || $photo->hidden) {
				continue;
			}
			$stop = $byStop[$photo->stopId] ?? ['waypoints' => [], 'first' => null, 'day' => null, 'position' => null];
			if ($photo->latitude !== null && $photo->longitude !== null) {
				$ts = $photo->takenAt === null ? null : self::timestampOf($photo->takenAt);
				$stop['waypoints'][] = [$photo->latitude, $photo->longitude, $ts];
			}
			if ($photo->takenAt !== null && ($stop['first'] === null || $photo->takenAt < $stop['first'])) {
				$stop['first'] = $photo->takenAt;
				$stop['day'] = substr($photo->takenAt, 0, 10);
			}
			$byStop[$photo->stopId] = $stop;
		}
		self::applyStopFields($byStop, $stops, $places);
		$located = array_filter($byStop, static fn (array $stop): bool => $stop['waypoints'] !== [] && self::matchesDay($stop['day'], $day));
		uksort($located, static fn (string $a, string $b): int => [
			$located[$a]['day'] === null,
			$located[$a]['day'],
			$located[$a]['position'] === null,
			$located[$a]['position'],
			$located[$a]['first'] === null,
			$located[$a]['first'],
			$a,
		] <=> [
			$located[$b]['day'] === null,
			$located[$b]['day'],
			$located[$b]['position'] === null,
			$located[$b]['position'],
			$located[$b]['first'] === null,
			$located[$b]['first'],
			$b,
		]);
		$positions = [];
		foreach ($located as $stopId => $stop) {
			$cleaned = self::dropGpsSpikes($stop['waypoints']);
			[$lat, $lon] = $cleaned[0];
			$waypoints = count($cleaned) > 1 ? $cleaned : [];
			$positions[] = new StopPosition($stopId, $lat, $lon, $waypoints);
		}
		return $positions;
	}

	private static function timestampOf(string $takenAt): ?int {
		$dt = \DateTimeImmutable::createFromFormat('!' . PhotoFacts::TIME_FORMAT, $takenAt, new \DateTimeZone('UTC'));
		return $dt === false ? null : $dt->getTimestamp();
	}

	/**
	 * Drops transient GPS spikes (jumps > 500 m at > 200 km/h that return within JOIN_RADIUS_METRES)
	 * so impossible single-photo coordinates do not distort routes or distances.
	 *
	 * @param list<array{float, float, ?int}> $waypoints
	 * @return list<array{float, float}>
	 */
	private static function dropGpsSpikes(array $waypoints): array {
		$count = count($waypoints);
		if ($count < 3) {
			return array_map(static fn (array $wp): array => [$wp[0], $wp[1]], $waypoints);
		}
		/** @var list<array{float, float}> $kept */
		$kept = [[$waypoints[0][0], $waypoints[0][1]]];
		$prevLat = $waypoints[0][0];
		$prevLon = $waypoints[0][1];
		$prevTs = $waypoints[0][2];
		for ($i = 1; $i < $count - 1; $i++) {
			[$lat, $lon, $ts] = $waypoints[$i];
			[$nextLat, $nextLon, $nextTs] = $waypoints[$i + 1];
			$distIn = Distance::metres($prevLat, $prevLon, $lat, $lon);
			$distBack = Distance::metres($prevLat, $prevLon, $nextLat, $nextLon);
			$isSpike = false;
			if ($distIn > 500.0 && $distBack <= StopGrouper::JOIN_RADIUS_METRES && $prevTs !== null && $ts !== null && $nextTs !== null) {
				$dtIn = max(1, $ts - $prevTs);
				$distOut = Distance::metres($lat, $lon, $nextLat, $nextLon);
				$dtOut = max(1, $nextTs - $ts);
				$isSpike = ($distIn / $dtIn) > StopGrouper::MAX_PLAUSIBLE_SPEED_MPS
					|| ($distOut / $dtOut) > StopGrouper::MAX_PLAUSIBLE_SPEED_MPS;
			}
			if (!$isSpike) {
				$kept[] = [$lat, $lon];
				$prevLat = $lat;
				$prevLon = $lon;
				$prevTs = $ts;
			}
		}
		$kept[] = [$waypoints[$count - 1][0], $waypoints[$count - 1][1]];
		return $kept;
	}

	/**
	 * @param array<string, array{waypoints: list<array{float, float, ?int}>, first: ?string, day: ?string, position: ?int}> $byStop
	 * @param list<Stop> $stops
	 * @param list<Place> $places
	 */
	private static function applyStopFields(array &$byStop, array $stops, array $places): void {
		if ($stops === []) {
			return;
		}
		$placesById = [];
		foreach ($places as $place) {
			if ($place->latitude !== null && $place->longitude !== null) {
				$placesById[$place->id] = $place;
			}
		}
		foreach ($stops as $stop) {
			if (isset($byStop[$stop->id])) {
				$byStop[$stop->id]['position'] = $stop->position;
				if ($byStop[$stop->id]['day'] === null && $stop->date !== null) {
					$byStop[$stop->id]['day'] = $stop->date;
				}
			}
			if (($byStop[$stop->id]['waypoints'] ?? []) !== []) {
				continue;
			}
			$coords = self::fallbackCoordinates($stop, $placesById);
			if ($coords === null) {
				continue;
			}
			$entry = $byStop[$stop->id] ?? ['waypoints' => [], 'first' => null, 'day' => $stop->date, 'position' => $stop->position];
			$entry['waypoints'] = [[$coords[0], $coords[1], null]];
			$byStop[$stop->id] = $entry;
		}
	}

	/**
	 * @param array<string, Place> $placesById
	 * @return array{float, float}|null
	 */
	private static function fallbackCoordinates(Stop $stop, array $placesById): ?array {
		if ($stop->latitude !== null && $stop->longitude !== null) {
			return [$stop->latitude, $stop->longitude];
		}
		if ($stop->match === Stop::MATCH_CONFIRMED && $stop->placeId !== null) {
			$place = $placesById[$stop->placeId] ?? null;
			if ($place !== null && $place->latitude !== null && $place->longitude !== null) {
				return [$place->latitude, $place->longitude];
			}
		}
		return null;
	}

	private static function matchesDay(?string $stopDay, ?string $day): bool {
		if ($day === null) {
			return true;
		}
		if ($day === self::UNDATED) {
			return $stopDay === null;
		}
		return $stopDay === $day;
	}
}
