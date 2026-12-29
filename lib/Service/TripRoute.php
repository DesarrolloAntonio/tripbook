<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\TripRouteStore;
use OCA\Tripbook\Exception\NoRoute;
use OCA\Tripbook\Http\OsrmClient;
use OCA\Tripbook\ResponseDefinitions;

/**
 * The way from stop to stop of a trip: on foot for nearby stops, by road between further ones,
 * and a straight leg where no path joins them or the next stop is a flight away.
 *
 * @psalm-import-type TripbookTripRoute from ResponseDefinitions
 * @psalm-import-type TripbookRouteSegment from ResponseDefinitions
 * @psalm-import-type TripbookRouteLeg from ResponseDefinitions
 * @psalm-import-type ResolvedRouteRun from TripRouteStore
 * @psalm-import-type StoredRoute from TripRouteStore
 * @psalm-import-type StoredFullDistance from TripRouteStore
 */
final class TripRoute {
	/** Consecutive photos within a stop closer than this collapse into one route waypoint. */
	public const int WAYPOINT_MIN_METRES = 50;
	/** Consecutive stops up to this far apart, in a straight line, are routed on foot. */
	public const int WALK_METRES = 2_000;
	/** Stops farther apart than this, in a straight line, were not driven between. */
	public const int FLIGHT_METRES = 500_000;
	/** A longer stretch is asked in parts, each starting where the one before ended. */
	public const int MAX_POINTS_PER_REQUEST = 50;
	public const string FOOT = 'foot';
	public const string ROAD = 'road';
	public const string STRAIGHT = 'straight';
	/** Decimals of a degree that tell two stops apart: about a metre. */
	private const int POSITION_DECIMALS = 5;
	private const string ROUTE_VERSION = 'v4:';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly OsrmClient $osrm,
		private readonly TripRouteStore $store,
	) {
	}

	/**
	 * @param list<StopPosition> $stops in the order they were visited
	 * @param ?string $day optional YYYY-MM-DD or `undated` when routing a single day
	 * @param bool $public true when routing home-sanitized points for a public share link
	 * @return TripbookTripRoute
	 */
	public function between(string $userId, string $tripId, array $stops, ?string $day = null, bool $public = false): array {
		$deduped = self::deduplicate($stops);
		$points = $deduped['points'];
		if (count($points) < 2) {
			return [
				'distanceM' => 0,
				'segments' => [],
				'legs' => self::attachStopIds($stops, $deduped['firstPointIndices'], $deduped['lastPointIndices'], []),
			];
		}
		$scope = TripRouteStore::scope($day, $public);
		$stored = $this->routeForPoints($userId, $tripId, $scope, $points);
		return [
			'distanceM' => $stored['distanceM'],
			'segments' => $stored['segments'],
			'legs' => self::attachStopIds($stops, $deduped['firstPointIndices'], $deduped['lastPointIndices'], $stored['legs']),
		];
	}

	/**
	 * Returns the already-stored complete route for `$stops` without calling OSRM, or null when no
	 * complete matching route is cached. Returns an empty route when fewer than two points exist.
	 *
	 * @param list<StopPosition> $stops in the order they were visited
	 * @param ?string $day optional YYYY-MM-DD or `undated`
	 * @param bool $public true when routing home-sanitized points for a public share link
	 * @return ?TripbookTripRoute
	 */
	public function cachedBetween(string $userId, string $tripId, array $stops, ?string $day = null, bool $public = false): ?array {
		$deduped = self::deduplicate($stops);
		$points = $deduped['points'];
		if (count($points) < 2) {
			return [
				'distanceM' => 0,
				'segments' => [],
				'legs' => self::attachStopIds($stops, $deduped['firstPointIndices'], $deduped['lastPointIndices'], []),
			];
		}
		$scope = TripRouteStore::scope($day, $public);
		$stored = $this->store->find($userId, $tripId, $scope, self::pointsHash($points));
		if ($stored === null || ($stored['partial'] ?? false)) {
			return null;
		}
		return [
			'distanceM' => $stored['distanceM'],
			'segments' => $stored['segments'],
			'legs' => self::attachStopIds($stops, $deduped['firstPointIndices'], $deduped['lastPointIndices'], $stored['legs']),
		];
	}

	/**
	 * Preloads stored full-trip routed distances for every trip of a user in one query.
	 *
	 * @return array<string, StoredFullDistance>
	 */
	public function storedFullDistances(string $userId): array {
		return $this->store->findFullDistancesForUser($userId);
	}

	/**
	 * Total distance in metres for `$stops` without making any external OSRM requests: returns the
	 * stored routed distance when `$stored` matches the current points (`estimated: false`),
	 * otherwise the great-circle sum across consecutive points (`estimated: true`), or null when
	 * fewer than two distinct points are located.
	 *
	 * @param list<StopPosition> $stops in the order they were visited
	 * @param ?StoredFullDistance $stored preloaded entry from storedFullDistances()
	 * @return array{distanceM: int, estimated: bool}|null
	 */
	public function storedOrStraightDistanceM(array $stops, ?array $stored): ?array {
		$points = self::deduplicate($stops)['points'];
		if (count($points) < 2) {
			return null;
		}
		if ($stored !== null && $stored['pointsHash'] === self::pointsHash($points)) {
			return ['distanceM' => $stored['distanceM'], 'estimated' => false];
		}
		return ['distanceM' => self::length($points), 'estimated' => true];
	}

	/**
	 * @param list<array{float, float}> $points
	 * @return StoredRoute
	 */
	private function routeForPoints(string $userId, string $tripId, string $scope, array $points): array {
		$pointsHash = self::pointsHash($points);
		$stored = $this->store->find($userId, $tripId, $scope, $pointsHash);
		if ($stored !== null && !($stored['partial'] ?? false)) {
			return $stored;
		}
		$resolvedRuns = ($stored !== null && isset($stored['resolvedRuns'])) ? $stored['resolvedRuns'] : [];
		$segments = [];
		$legs = [];
		$distance = 0;
		$complete = true;
		$serviceFailed = false;
		$resolvedAnyNew = false;

		foreach (self::runs($points) as $index => [$kind, $run]) {
			if (isset($resolvedRuns[$index])) {
				$cached = $resolvedRuns[$index];
				$segments[] = $cached['segment'];
				$distance += $cached['distanceM'];
				$legs = [...$legs, ...$cached['legs']];
				continue;
			}
			if ($kind === self::STRAIGHT) {
				$segment = self::straight($run);
				$runDistance = self::length($run);
				$runLegs = self::legsOfRun($run, null, self::STRAIGHT);
				$resolvedRuns[$index] = ['segment' => $segment, 'distanceM' => $runDistance, 'legs' => $runLegs];
				$segments[] = $segment;
				$distance += $runDistance;
				$legs = [...$legs, ...$runLegs];
				continue;
			}
			if ($serviceFailed) {
				$complete = false;
				$segments[] = self::straight($run);
				$distance += self::length($run);
				$legs = [...$legs, ...self::legsOfRun($run, null, self::STRAIGHT)];
				continue;
			}

			$resolved = $this->askRun($kind, $run);
			$road = $resolved['road'];
			$resolvedKind = $resolved['kind'];
			$segment = $road === null ? self::straight($run) : ['kind' => $resolvedKind, 'coordinates' => $road['coordinates']];
			$runDistance = $road === null ? self::length($run) : $road['distanceM'];
			$runLegs = self::legsOfRun($run, $road, $resolvedKind);
			$segments[] = $segment;
			$distance += $runDistance;
			$legs = [...$legs, ...$runLegs];

			if ($resolved['complete']) {
				$resolvedRuns[$index] = ['segment' => $segment, 'distanceM' => $runDistance, 'legs' => $runLegs];
				$resolvedAnyNew = true;
			} else {
				$complete = false;
				$serviceFailed = true;
			}
		}

		$route = ['distanceM' => $distance, 'segments' => $segments, 'legs' => $legs];
		if ($complete) {
			$this->store->save($userId, $tripId, $scope, $pointsHash, $route);
		} elseif ($resolvedAnyNew) {
			$this->store->save($userId, $tripId, $scope, $pointsHash, [
				...$route,
				'partial' => true,
				'resolvedRuns' => $resolvedRuns,
			]);
		}
		return $route;
	}

	/** @param list<array{float, float}> $points */
	private static function pointsHash(array $points): string {
		return hash('sha256', self::ROUTE_VERSION . json_encode($points, JSON_THROW_ON_ERROR));
	}

	/**
	 * Resolves one stretch via OSRM. A walking stretch falls back to driving only when OSRM
	 * explicitly reports NoRoute; when the routing service fails or times out, no fallback
	 * request is made so the caller's circuit breaker can stop asking immediately.
	 *
	 * @param list<array{float, float}> $run
	 * @return array{kind: string, road: ?array{distanceM: int, coordinates: list<array{float, float}>, legs: list<array{distanceM: int, durationS: int}>}, complete: bool}
	 */
	private function askRun(string $kind, array $run): array {
		if ($kind === self::STRAIGHT) {
			return ['kind' => self::STRAIGHT, 'road' => null, 'complete' => true];
		}
		if ($kind === self::FOOT) {
			try {
				$walk = $this->osrm->line($run, OsrmClient::PROFILE_FOOT);
				if ($walk !== null) {
					return ['kind' => self::FOOT, 'road' => $walk, 'complete' => true];
				}
				return ['kind' => self::STRAIGHT, 'road' => null, 'complete' => false];
			} catch (NoRoute) {
				return $this->askRun(self::ROAD, $run);
			}
		}
		try {
			$road = $this->osrm->line($run, OsrmClient::PROFILE_DRIVING);
			return ['kind' => $road === null ? self::STRAIGHT : self::ROAD, 'road' => $road, 'complete' => $road !== null];
		} catch (NoRoute) {
			return ['kind' => self::STRAIGHT, 'road' => null, 'complete' => true];
		}
	}

	/**
	 * Expands each stop into its chronological photo waypoints (collapsing consecutive photos
	 * within WAYPOINT_MIN_METRES inside each stop, while always preserving the stop's anchor
	 * point so its numbered marker stays on the route line).
	 *
	 * @param list<StopPosition> $stops
	 * @return array{points: list<array{float, float}>, firstPointIndices: list<int>, lastPointIndices: list<int>}
	 */
	private static function deduplicate(array $stops): array {
		$points = [];
		$firstPointIndices = [];
		$lastPointIndices = [];
		foreach ($stops as $stop) {
			$raw = $stop->waypoints !== [] ? $stop->waypoints : [[$stop->latitude, $stop->longitude]];
			$stopPoints = [];
			foreach ($raw as $waypoint) {
				$rounded = [round($waypoint[0], self::POSITION_DECIMALS), round($waypoint[1], self::POSITION_DECIMALS)];
				if ($stopPoints === []) {
					$stopPoints[] = $rounded;
					continue;
				}
				$prev = $stopPoints[count($stopPoints) - 1];
				if (Distance::metres($prev[0], $prev[1], $rounded[0], $rounded[1]) >= self::WAYPOINT_MIN_METRES) {
					$stopPoints[] = $rounded;
				}
			}
			foreach ($stopPoints as $index => $point) {
				if ($points === [] || $points[count($points) - 1] !== $point) {
					$points[] = $point;
				}
				if ($index === 0) {
					$firstPointIndices[] = count($points) - 1;
				}
			}
			$lastPointIndices[] = count($points) - 1;
		}
		return ['points' => $points, 'firstPointIndices' => $firstPointIndices, 'lastPointIndices' => $lastPointIndices];
	}

	/**
	 * Maps consecutive stops to the leg strictly between leaving the previous stop (its last
	 * waypoint) and arriving at the next stop (its first waypoint), without adding intra-stop
	 * movement.
	 *
	 * @param list<StopPosition> $stops
	 * @param list<int> $firstPointIndices first route point index of each stop
	 * @param list<int> $lastPointIndices last route point index of each stop
	 * @param list<array{kind: string, distanceM: int, durationS: ?int}> $pointLegs one per consecutive pair of `$points`
	 * @return list<TripbookRouteLeg>
	 */
	private static function attachStopIds(array $stops, array $firstPointIndices, array $lastPointIndices, array $pointLegs): array {
		$legs = [];
		for ($i = 1; $i < count($stops); $i++) {
			$from = $stops[$i - 1];
			$to = $stops[$i];
			$fromPoint = $lastPointIndices[$i - 1];
			$toPoint = $firstPointIndices[$i];
			if ($fromPoint === $toPoint) {
				$legs[] = ['fromStopId' => $from->stopId, 'toStopId' => $to->stopId, 'kind' => self::ROAD, 'distanceM' => 0, 'durationS' => 0];
				continue;
			}
			$leg = $pointLegs[$fromPoint] ?? null;
			if ($leg !== null) {
				$legs[] = ['fromStopId' => $from->stopId, 'toStopId' => $to->stopId, ...$leg];
			}
		}
		return $legs;
	}

	/**
	 * @param list<array{float, float}> $run
	 * @param array{distanceM: int, coordinates: list<array{float, float}>, legs?: list<array{distanceM: int, durationS: int}>}|null $road
	 * @return list<array{kind: string, distanceM: int, durationS: ?int}>
	 */
	private static function legsOfRun(array $run, ?array $road, string $resolvedKind): array {
		$expected = count($run) - 1;
		$roadLegs = $road['legs'] ?? [];
		if ($road !== null && count($roadLegs) === $expected) {
			return array_map(
				static fn (array $leg): array => ['kind' => $resolvedKind, 'distanceM' => $leg['distanceM'], 'durationS' => $leg['durationS']],
				$roadLegs,
			);
		}
		$kind = $road === null ? self::STRAIGHT : $resolvedKind;
		$legs = [];
		for ($i = 1; $i < count($run); $i++) {
			$legs[] = [
				'kind' => $kind,
				'distanceM' => (int)round(Distance::metres($run[$i - 1][0], $run[$i - 1][1], $run[$i][0], $run[$i][1])),
				'durationS' => null,
			];
		}
		return $legs;
	}

	/**
	 * Cuts the way into walking stretches, road stretches, and flights.
	 *
	 * @param list<array{float, float}> $points
	 * @return list<array{string, list<array{float, float}>}> the kind and the points of each, at least two
	 */
	private static function runs(array $points): array {
		/** @var list<array{string, list<array{float, float}>}> $runs */
		$runs = [];
		$currentKind = null;
		/** @var list<array{float, float}> $current */
		$current = [];
		for ($i = 1; $i < count($points); $i++) {
			$from = $points[$i - 1];
			$to = $points[$i];
			$edgeKind = self::edgeKind($from, $to);
			if ($edgeKind === self::STRAIGHT) {
				if ($current !== [] && $currentKind !== null) {
					$runs[] = [$currentKind, $current];
					$current = [];
					$currentKind = null;
				}
				$runs[] = [self::STRAIGHT, [$from, $to]];
				continue;
			}
			if ($current !== [] && $currentKind !== null && $currentKind !== $edgeKind) {
				$runs[] = [$currentKind, $current];
				$current = [];
			}
			$currentKind = $edgeKind;
			$current = $current === [] ? [$from, $to] : [...$current, $to];
			if (count($current) === self::MAX_POINTS_PER_REQUEST) {
				$runs[] = [$currentKind, $current];
				$current = [];
				$currentKind = null;
			}
		}
		if ($current !== [] && $currentKind !== null) {
			$runs[] = [$currentKind, $current];
		}
		return $runs;
	}

	/**
	 * @param array{float, float} $from
	 * @param array{float, float} $to
	 */
	private static function edgeKind(array $from, array $to): string {
		$metres = Distance::metres($from[0], $from[1], $to[0], $to[1]);
		if ($metres > self::FLIGHT_METRES) {
			return self::STRAIGHT;
		}
		return $metres <= self::WALK_METRES ? self::FOOT : self::ROAD;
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
