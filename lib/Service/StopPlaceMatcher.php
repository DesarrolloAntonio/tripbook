<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Place;

/**
 * Finds the place a stop of a trip was probably at: the nearest of the user's places with
 * coordinates, when it is within the radius. Two stops may get the same place (the hotel of
 * two nights).
 */
final class StopPlaceMatcher {
	/**
	 * @param list<StopPosition> $stops
	 * @param list<Place> $places
	 * @return array<string, string> the id of the place by the id of its stop; a stop with no place near is left out
	 */
	public static function suggest(array $stops, array $places, int $radiusMetres): array {
		$suggestions = [];
		foreach ($stops as $stop) {
			$nearest = self::nearest($stop, $places, $radiusMetres);
			if ($nearest !== null) {
				$suggestions[$stop->stopId] = $nearest->id;
			}
		}
		return $suggestions;
	}

	/** @param list<Place> $places */
	private static function nearest(StopPosition $stop, array $places, int $radiusMetres): ?Place {
		$nearest = null;
		$nearestMetres = INF;
		foreach ($places as $place) {
			if ($place->latitude === null || $place->longitude === null) {
				continue;
			}
			$metres = Distance::metres($stop->latitude, $stop->longitude, $place->latitude, $place->longitude);
			// Of two places equally far the first stays.
			if ($metres <= $radiusMetres && $metres < $nearestMetres) {
				[$nearest, $nearestMetres] = [$place, $metres];
			}
		}
		return $nearest;
	}
}
