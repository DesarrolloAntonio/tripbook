<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\TripPhoto;

/**
 * Reads where and when the stops of a trip were from its photos (stops store neither).
 */
final class StopPositions {
	public const string UNDATED = 'undated';

	/**
	 * @param list<TripPhoto> $photos the live photos of one trip
	 * @param ?string $day optional YYYY-MM-DD date (or `undated`) to keep only stops starting on that day
	 * @return list<StopPosition> the stops with visible located photos, in the order they were
	 *                            first photographed (undated ones last), then by id
	 */
	public static function of(array $photos, ?string $day = null): array {
		/** @var array<string, array{latitudes: list<float>, longitudes: list<float>, first: ?string}> $stops */
		$stops = [];
		foreach ($photos as $photo) {
			if ($photo->stopId === null || $photo->hidden) {
				continue;
			}
			$stop = $stops[$photo->stopId] ?? ['latitudes' => [], 'longitudes' => [], 'first' => null];
			if ($photo->latitude !== null && $photo->longitude !== null) {
				$stop['latitudes'][] = $photo->latitude;
				$stop['longitudes'][] = $photo->longitude;
			}
			if ($photo->takenAt !== null && ($stop['first'] === null || $photo->takenAt < $stop['first'])) {
				$stop['first'] = $photo->takenAt;
			}
			$stops[$photo->stopId] = $stop;
		}
		$located = array_filter($stops, static fn (array $stop): bool => $stop['latitudes'] !== [] && self::matchesDay($stop['first'], $day));
		uksort($located, static fn (string $a, string $b): int => [$located[$a]['first'] === null, $located[$a]['first'], $a] <=> [$located[$b]['first'] === null, $located[$b]['first'], $b]);
		$positions = [];
		foreach ($located as $stopId => $stop) {
			$positions[] = new StopPosition($stopId, array_sum($stop['latitudes']) / count($stop['latitudes']), array_sum($stop['longitudes']) / count($stop['longitudes']));
		}
		return $positions;
	}

	private static function matchesDay(?string $first, ?string $day): bool {
		if ($day === null) {
			return true;
		}
		if ($day === self::UNDATED) {
			return $first === null;
		}
		return $first !== null && substr($first, 0, 10) === $day;
	}
}
