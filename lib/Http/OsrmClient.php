<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Http;

use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Exception\NoRoute;
use OCA\Tripbook\Service\ServiceUrl;
use OCP\AppFramework\Http;
use OCP\IAppConfig;

/**
 * Driving and walking routes through OSRM servers (admin configurable).
 */
class OsrmClient {
	public const string PROFILE_DRIVING = 'driving';
	public const string PROFILE_FOOT = 'foot';
	/** Public FOSSGIS foot routing host: usage policy allows at most one request per second. */
	private const string PUBLIC_FOOT_HOST = 'routing.openstreetmap.de';
	/** Answers of OSRM for points that no road joins, or that lie far from every road. */
	private const array NO_ROUTE_CODES = ['NoRoute', 'NoSegment'];
	/** A place this far from the nearest road is not reached by car. */
	private const int MAX_METRES_TO_THE_ROAD = 25_000;
	/** A place this far from the nearest footpath is not reached on foot. */
	private const int MAX_METRES_TO_THE_FOOTWAY = 2_000;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly JsonFetcher $fetcher,
		private readonly IAppConfig $config,
		private readonly RequestPace $pace,
	) {
	}

	/**
	 * @return array{durationS: int, distanceM: int}|null seconds and metres, rounded; null when
	 *                                                    the service is unreachable or its answer unusable
	 * @throws NoRoute when the service answers that no road joins the two points
	 */
	public function route(float $fromLat, float $fromLon, float $toLat, float $toLon): ?array {
		$route = $this->ask([[$fromLat, $fromLon], [$toLat, $toLon]], 'overview=false');
		if ($route === null || !is_numeric($route['duration'] ?? null)) {
			return null;
		}
		return ['durationS' => (int)round((float)$route['duration']), 'distanceM' => self::metres($route)];
	}

	/**
	 * The way through the points, in their order.
	 *
	 * @param list<array{float, float}> $points latitude and longitude of each, at least two
	 * @param string $profile OsrmClient::PROFILE_DRIVING or OsrmClient::PROFILE_FOOT
	 * @return array{distanceM: int, coordinates: list<array{float, float}>, legs: list<array{distanceM: int, durationS: int}>}|null
	 *                                                                                                                               the length, the line (longitude first, as GeoJSON) and one leg per consecutive pair
	 *                                                                                                                               when OSRM returns them; null when the service is unreachable or its answer unusable
	 * @throws NoRoute when the service answers that no way joins the points
	 */
	public function line(array $points, string $profile = self::PROFILE_DRIVING): ?array {
		$route = $this->ask($points, 'overview=full&geometries=geojson', $profile);
		/** @var mixed $geometry */
		$geometry = $route['geometry'] ?? null;
		$coordinates = is_array($geometry) ? self::coordinates($geometry['coordinates'] ?? null) : null;
		if ($route === null || $coordinates === null) {
			return null;
		}
		return [
			'distanceM' => self::metres($route),
			'coordinates' => $coordinates,
			'legs' => self::legs($route['legs'] ?? null, count($points) - 1),
		];
	}

	/**
	 * @param list<array{float, float}> $points latitude and longitude of each
	 * @return array<array-key, mixed>|null the first route of the answer, which has a distance
	 * @throws NoRoute
	 */
	private function ask(array $points, string $query, string $profile = self::PROFILE_DRIVING): ?array {
		$isFoot = $profile === self::PROFILE_FOOT;
		$base = rtrim(
			ServiceUrl::of(
				$this->config,
				$isFoot ? ConfigLexicon::OSRM_FOOT_URL : ConfigLexicon::OSRM_URL,
				$isFoot ? ConfigLexicon::OSRM_FOOT_URL_DEFAULT : ConfigLexicon::OSRM_URL_DEFAULT,
			),
			'/',
		);
		if ($isFoot && strtolower((string)parse_url($base, PHP_URL_HOST)) === self::PUBLIC_FOOT_HOST && !$this->pace->takeTurn('osrm-foot')) {
			return null;
		}
		// OSRM takes longitude first.
		$path = implode(';', array_map(static fn (array $point): string => self::coordinate($point[1]) . ',' . self::coordinate($point[0]), $points));
		// OSRM says that it found no route with a 400.
		$body = $this->fetcher->getFromConfiguredService($base . '/route/v1/' . $profile . '/' . $path . '?' . $query, [], [Http::STATUS_OK, Http::STATUS_BAD_REQUEST]);
		if ($body === null) {
			return null;
		}
		$maxSnap = $isFoot ? self::MAX_METRES_TO_THE_FOOTWAY : self::MAX_METRES_TO_THE_ROAD;
		if (in_array($body['code'] ?? null, self::NO_ROUTE_CODES, true) || self::endsFarFromThePoints($body, $maxSnap)) {
			throw new NoRoute();
		}
		/** @var mixed $route */
		$route = is_array($body['routes'] ?? null) ? ($body['routes'][0] ?? null) : null;
		return is_array($route) && is_numeric($route['distance'] ?? null) ? $route : null;
	}

	/** @param array<array-key, mixed> $route a route that has a distance */
	private static function metres(array $route): int {
		return (int)round((float)$route['distance']);
	}

	/** @return list<array{float, float}>|null null unless the value is a line of at least two points */
	private static function coordinates(mixed $value): ?array {
		if (!is_array($value) || count($value) < 2) {
			return null;
		}
		$coordinates = [];
		/** @var mixed $point */
		foreach ($value as $point) {
			if (!is_array($point) || !is_numeric($point[0] ?? null) || !is_numeric($point[1] ?? null)) {
				return null;
			}
			$coordinates[] = [(float)$point[0], (float)$point[1]];
		}
		return $coordinates;
	}

	/**
	 * @return list<array{distanceM: int, durationS: int}> empty unless OSRM returned one usable leg per consecutive pair
	 */
	private static function legs(mixed $value, int $expected): array {
		if (!is_array($value) || count($value) !== $expected) {
			return [];
		}
		$legs = [];
		/** @var mixed $leg */
		foreach ($value as $leg) {
			if (!is_array($leg) || !is_numeric($leg['distance'] ?? null) || !is_numeric($leg['duration'] ?? null)) {
				return [];
			}
			$legs[] = [
				'distanceM' => (int)round((float)$leg['distance']),
				'durationS' => (int)round((float)$leg['duration']),
			];
		}
		return $legs;
	}

	/**
	 * OSRM moves each point to the nearest road it knows, however far: for a place overseas that
	 * is a road on this side of the sea, and the route to it says nothing about the place.
	 *
	 * @param array<array-key, mixed> $body
	 */
	private static function endsFarFromThePoints(array $body, int $maxMetres): bool {
		/** @var mixed $waypoint */
		foreach (is_array($body['waypoints'] ?? null) ? $body['waypoints'] : [] as $waypoint) {
			if (is_array($waypoint) && is_numeric($waypoint['distance'] ?? null) && (float)$waypoint['distance'] > $maxMetres) {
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
