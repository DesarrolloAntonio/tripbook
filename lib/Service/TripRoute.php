<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Exception\NoRoute;
use OCA\Tripbook\Http\OsrmClient;
use OCA\Tripbook\ResponseDefinitions;
use OCP\ICache;
use OCP\ICacheFactory;

/**
 * The way from stop to stop of a trip: by road where a road joins them, and a straight leg
 * where none does or the next stop is a flight away.
 *
 * @psalm-import-type TripbookTripRoute from ResponseDefinitions
 * @psalm-import-type TripbookRouteSegment from ResponseDefinitions
 */
final class TripRoute {
	/** Stops farther apart than this, in a straight line, were not driven between. */
	public const int FLIGHT_METRES = 500_000;
	/** A longer road is asked in parts, each starting where the one before ended. */
	public const int MAX_POINTS_PER_REQUEST = 50;
	public const string ROAD = 'road';
	public const string STRAIGHT = 'straight';
	private const int TTL_SECONDS = 30 * 24 * 3600;
	/** Decimals of a degree that tell two stops apart: about a metre. */
	private const int POSITION_DECIMALS = 5;

	private readonly ICache $cache;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly OsrmClient $osrm,
		ICacheFactory $cacheFactory,
	) {
		$this->cache = $cacheFactory->createDistributed('tripbook_route');
	}

	/**
	 * @param list<StopPosition> $stops in the order they were visited
	 * @return TripbookTripRoute
	 */
	public function between(array $stops): array {
		$points = self::points($stops);
		$key = hash('sha256', json_encode($points, JSON_THROW_ON_ERROR));
		/** @var mixed $cached */
		$cached = $this->cache->get($key);
		/** @var TripbookTripRoute|null $route */
		$route = is_string($cached) ? json_decode($cached, true) : null;
		if (is_array($route)) {
			return $route;
		}
		$segments = [];
		$distance = 0;
		$complete = true;
		foreach (self::runs($points) as [$kind, $run]) {
			$road = null;
			if ($kind === self::ROAD) {
				try {
					$road = $this->osrm->line($run);
					$complete = $complete && $road !== null;
				} catch (NoRoute) {
				}
			}
			$segments[] = $road === null ? self::straight($run) : ['kind' => self::ROAD, 'coordinates' => $road['coordinates']];
			$distance += $road === null ? self::length($run) : $road['distanceM'];
		}
		$route = ['distanceM' => $distance, 'segments' => $segments];
		if ($complete) {
			$this->cache->set($key, json_encode($route, JSON_THROW_ON_ERROR), self::TTL_SECONDS);
		}
		return $route;
	}

	/**
	 * @param list<StopPosition> $stops
	 * @return list<array{float, float}> latitude and longitude of each stop, one for stops on the same spot in a row
	 */
	private static function points(array $stops): array {
		$points = [];
		foreach ($stops as $stop) {
			$point = [round($stop->latitude, self::POSITION_DECIMALS), round($stop->longitude, self::POSITION_DECIMALS)];
			if ($points === [] || $points[count($points) - 1] !== $point) {
				$points[] = $point;
			}
		}
		return $points;
	}

	/**
	 * Cuts the way into stretches to ask the road of, and flights.
	 *
	 * @param list<array{float, float}> $points
	 * @return list<array{string, list<array{float, float}>}> the kind and the points of each, at least two
	 */
	private static function runs(array $points): array {
		/** @var list<array{string, list<array{float, float}>}> $runs */
		$runs = [];
		/** @var list<array{float, float}> $road */
		$road = [];
		for ($i = 1; $i < count($points); $i++) {
			$from = $points[$i - 1];
			$to = $points[$i];
			if (Distance::metres($from[0], $from[1], $to[0], $to[1]) > self::FLIGHT_METRES) {
				if ($road !== []) {
					$runs[] = [self::ROAD, $road];
					$road = [];
				}
				$runs[] = [self::STRAIGHT, [$from, $to]];
				continue;
			}
			$road = $road === [] ? [$from, $to] : [...$road, $to];
			if (count($road) === self::MAX_POINTS_PER_REQUEST) {
				$runs[] = [self::ROAD, $road];
				$road = [];
			}
		}
		if ($road !== []) {
			$runs[] = [self::ROAD, $road];
		}
		return $runs;
	}

	/**
	 * @param list<array{float, float}> $points latitude and longitude
	 * @return TripbookRouteSegment
	 */
	private static function straight(array $points): array {
		// GeoJSON order is longitude, latitude.
		return ['kind' => self::STRAIGHT, 'coordinates' => array_map(static fn (array $point): array => [$point[1], $point[0]], $points)];
	}

	/** @param list<array{float, float}> $points latitude and longitude */
	private static function length(array $points): int {
		$metres = 0.0;
		for ($i = 1; $i < count($points); $i++) {
			$metres += Distance::metres($points[$i - 1][0], $points[$i - 1][1], $points[$i][0], $points[$i][1]);
		}
		return (int)round($metres);
	}
}
