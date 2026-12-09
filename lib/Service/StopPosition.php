<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

/**
 * Where a stop is: its first visible located photo (or fallback stop/place coordinates), plus
 * the chronological waypoints of its visible located photos when there is more than one.
 */
final readonly class StopPosition {
	/**
	 * @param list<array{float, float}> $waypoints chronological [lat, lon] of visible located photos;
	 *                                             empty means only [$latitude, $longitude]
	 */
	public function __construct(
		public string $stopId,
		public float $latitude,
		public float $longitude,
		public array $waypoints = [],
	) {
	}
}
