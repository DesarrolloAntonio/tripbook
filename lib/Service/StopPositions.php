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
	/**
	 * @param list<TripPhoto> $photos the live photos of one trip
	 * @return list<StopPosition> the stops with visible located photos, in the order they were
	 *                            first photographed (undated ones last), then by id
	 */
	public static function of(array $photos): array {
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
		$located = array_filter($stops, static fn (array $stop): bool => $stop['latitudes'] !== []);
		uksort($located, static fn (string $a, string $b): int => [$located[$a]['first'] === null, $located[$a]['first'], $a] <=> [$located[$b]['first'] === null, $located[$b]['first'], $b]);
		$positions = [];
		foreach ($located as $stopId => $stop) {
			$positions[] = new StopPosition($stopId, array_sum($stop['latitudes']) / count($stop['latitudes']), array_sum($stop['longitudes']) / count($stop['longitudes']));
		}
		return $positions;
	}
}
