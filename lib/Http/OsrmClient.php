<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Http;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ConfigLexicon;
use OCP\IAppConfig;

/**
 * Driving route between two points through an OSRM server (admin configurable).
 */
class OsrmClient {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly JsonFetcher $fetcher,
		private readonly IAppConfig $config,
	) {
	}

	/**
	 * @return array{durationS: int, distanceM: int}|null seconds and metres, rounded; null when
	 *                                                    the service is unreachable or finds no route
	 */
	public function route(float $fromLat, float $fromLon, float $toLat, float $toLon): ?array {
		$base = rtrim($this->config->getValueString(Application::APP_ID, ConfigLexicon::OSRM_URL, ConfigLexicon::OSRM_URL_DEFAULT), '/');
		// OSRM takes longitude first.
		$url = $base . '/route/v1/driving/' . self::coordinate($fromLon) . ',' . self::coordinate($fromLat)
			. ';' . self::coordinate($toLon) . ',' . self::coordinate($toLat) . '?overview=false';

		$body = $this->fetcher->getFromConfiguredService($url);
		/** @var mixed $route */
		$route = is_array($body['routes'] ?? null) ? ($body['routes'][0] ?? null) : null;
		if (!is_array($route) || !is_numeric($route['duration'] ?? null) || !is_numeric($route['distance'] ?? null)) {
			return null;
		}
		return ['durationS' => (int)round((float)$route['duration']), 'distanceM' => (int)round((float)$route['distance'])];
	}

	/** At most 6 decimals (about 10 cm), no exponent notation. */
	private static function coordinate(float $value): string {
		$text = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
		return $text === '-0' || $text === '' ? '0' : $text;
	}
}
