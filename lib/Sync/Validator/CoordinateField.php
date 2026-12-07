<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync\Validator;

/**
 * Shared validation for latitude/longitude pairs on places and stops.
 */
final class CoordinateField {
	public const float MAX_LATITUDE = 90.0;
	public const float MAX_LONGITUDE = 180.0;
	/** Decimals kept of a coordinate (about 1 cm). */
	public const int DECIMALS = 7;

	public static function latitude(mixed $value): ?float {
		return self::coordinate($value, self::MAX_LATITUDE);
	}

	public static function longitude(mixed $value): ?float {
		return self::coordinate($value, self::MAX_LONGITUDE);
	}

	/**
	 * Checks that latitude and longitude are both set or both null after an update.
	 *
	 * @param array<string, mixed> $normalized
	 * @param array<string, string> $errors
	 * @return array<string, string>
	 */
	public static function pairErrors(array $normalized, array $errors, ?float $currentLat, ?float $currentLon): array {
		if (isset($errors['latitude']) || isset($errors['longitude'])) {
			return [];
		}
		/** @psalm-suppress MixedAssignment */
		$latitude = array_key_exists('latitude', $normalized) ? $normalized['latitude'] : $currentLat;
		/** @psalm-suppress MixedAssignment */
		$longitude = array_key_exists('longitude', $normalized) ? $normalized['longitude'] : $currentLon;
		if (($latitude === null) === ($longitude === null)) {
			return [];
		}
		return array_fill_keys(['latitude', 'longitude'], 'latitude and longitude must be both set or both null');
	}

	private static function coordinate(mixed $value, float $limit): ?float {
		if ($value === null) {
			return null;
		}
		if ((!is_int($value) && !is_float($value)) || !is_finite((float)$value) || abs((float)$value) > $limit) {
			throw new \DomainException('must be a number between -' . $limit . ' and ' . $limit);
		}
		// Rounded, so that a value sent again compares equal to the stored one (no float churn).
		return round((float)$value, self::DECIMALS);
	}
}
