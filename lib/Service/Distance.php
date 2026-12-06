<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

final class Distance {
	/** The mean Earth radius used by the haversine formula. */
	private const float EARTH_RADIUS_METRES = 6_371_000.0;

	/** Great-circle distance between two points given in degrees (haversine formula). */
	public static function metres(float $fromLat, float $fromLon, float $toLat, float $toLon): float {
		$deltaLat = deg2rad($toLat - $fromLat);
		$deltaLon = deg2rad($toLon - $fromLon);
		$a = sin($deltaLat / 2) ** 2 + cos(deg2rad($fromLat)) * cos(deg2rad($toLat)) * sin($deltaLon / 2) ** 2;
		return 2 * self::EARTH_RADIUS_METRES * asin(sqrt($a));
	}
}
