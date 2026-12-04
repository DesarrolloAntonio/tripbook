<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Http;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Exception\NoRoute;
use OCP\AppFramework\Http;
use OCP\IAppConfig;

/**
 * Driving route between two points through an OSRM server (admin configurable).
 */
class OsrmClient {
	/** Answers of OSRM for points that no road joins, or that lie far from every road. */
	private const array NO_ROUTE_CODES = ['NoRoute', 'NoSegment'];
	/** A place this far from the nearest road is not reached by car. */
	private const int MAX_METRES_TO_THE_ROAD = 25_000;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly JsonFetcher $fetcher,
		private readonly IAppConfig $config,
	) {
	}

	/**
	 * @return array{durationS: int, distanceM: int}|null seconds and metres, rounded; null when
	 *                                                    the service is unreachable or its answer unusable
	 * @throws NoRoute when the service answers that no road joins the two points
	 */
	public function route(float $fromLat, float $fromLon, float $toLat, float $toLon): ?array {
		$base = rtrim($this->config->getValueString(Application::APP_ID, ConfigLexicon::OSRM_URL, ConfigLexicon::OSRM_URL_DEFAULT), '/');
		// OSRM takes longitude first.
		$url = $base . '/route/v1/driving/' . self::coordinate($fromLon) . ',' . self::coordinate($fromLat)
			. ';' . self::coordinate($toLon) . ',' . self::coordinate($toLat) . '?overview=false';

		// OSRM says that it found no route with a 400.
		$body = $this->fetcher->getFromConfiguredService($url, [], [Http::STATUS_OK, Http::STATUS_BAD_REQUEST]);
		if ($body === null) {
			return null;
		}
		if (in_array($body['code'] ?? null, self::NO_ROUTE_CODES, true) || self::endsFarFromThePoints($body)) {
			throw new NoRoute();
		}
		/** @var mixed $route */
		$route = is_array($body['routes'] ?? null) ? ($body['routes'][0] ?? null) : null;
		if (!is_array($route) || !is_numeric($route['duration'] ?? null) || !is_numeric($route['distance'] ?? null)) {
			return null;
		}
		return ['durationS' => (int)round((float)$route['duration']), 'distanceM' => (int)round((float)$route['distance'])];
	}

	/**
	 * OSRM moves each point to the nearest road it knows, however far: for a place overseas that
	 * is a road on this side of the sea, and the route to it says nothing about the place.
	 *
	 * @param array<array-key, mixed> $body
	 */
	private static function endsFarFromThePoints(array $body): bool {
		/** @var mixed $waypoint */
		foreach (is_array($body['waypoints'] ?? null) ? $body['waypoints'] : [] as $waypoint) {
			if (is_array($waypoint) && is_numeric($waypoint['distance'] ?? null) && (float)$waypoint['distance'] > self::MAX_METRES_TO_THE_ROAD) {
				return true;
			}
		}
		return false;
	}

	/** At most 6 decimals (about 10 cm), no exponent notation. */
	private static function coordinate(float $value): string {
		$text = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
		return $text === '-0' || $text === '' ? '0' : $text;
	}
}
