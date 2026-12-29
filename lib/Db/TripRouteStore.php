<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCA\Tripbook\ResponseDefinitions;
use OCP\DB\Exception as DbException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Persisted OSRM routes per user, trip and scope (private full/day and public full/day), keyed by
 * (user_id, trip_id, scope) and validated against points_hash so changed points or home-filtered
 * public views never serve a stale or private route.
 *
 * @psalm-import-type TripbookRouteSegment from ResponseDefinitions
 * @psalm-type ResolvedRouteRun = array{segment: TripbookRouteSegment, distanceM: int, legs: list<array{kind: string, distanceM: int, durationS: ?int}>}
 * @psalm-type StoredRoute = array{distanceM: int, segments: list<TripbookRouteSegment>, legs: list<array{kind: string, distanceM: int, durationS: ?int}>, partial?: bool, resolvedRuns?: array<int, ResolvedRouteRun>}
 * @psalm-type StoredFullDistance = array{pointsHash: string, distanceM: int}
 */
class TripRouteStore {
	public const string TABLE = 'tripbook_trip_routes';
	public const string SCOPE_FULL = 'full';
	public const string SCOPE_PUBLIC_FULL = 'public:full';
	/** Ids per IN list (Oracle limit). */
	private const int BATCH = 1000;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
	) {
	}

	public static function scope(?string $day = null, bool $public = false): string {
		$base = $day === null ? self::SCOPE_FULL : 'day:' . $day;
		return $public ? 'public:' . $base : $base;
	}

	/** @return StoredRoute|null */
	public function find(string $userId, string $tripId, string $scope, string $pointsHash): ?array {
		$qb = $this->connection->getQueryBuilder();
		$result = $qb->select('route')
			->from(self::TABLE)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('trip_id', $qb->createNamedParameter($tripId)))
			->andWhere($qb->expr()->eq('scope', $qb->createNamedParameter($scope)))
			->andWhere($qb->expr()->eq('points_hash', $qb->createNamedParameter($pointsHash)))
			->executeQuery();
		/** @var mixed $json */
		$json = $result->fetchOne();
		$result->closeCursor();
		if (!is_string($json)) {
			return null;
		}
		/** @var mixed $decoded */
		$decoded = json_decode($json, true);
		return self::decodeRoute($decoded);
	}

	/**
	 * Stored full-trip distances for every trip of the user, keyed by trip id.
	 *
	 * @return array<string, StoredFullDistance>
	 */
	public function findFullDistancesForUser(string $userId): array {
		$qb = $this->connection->getQueryBuilder();
		$result = $qb->select('trip_id', 'points_hash', 'distance_m')
			->from(self::TABLE)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('scope', $qb->createNamedParameter(self::SCOPE_FULL)))
			->executeQuery();
		/** @var list<array{trip_id: string, points_hash: string, distance_m: int|numeric-string}> $rows */
		$rows = $result->fetchAll();
		$result->closeCursor();

		$byTrip = [];
		foreach ($rows as $row) {
			$byTrip[$row['trip_id']] = [
				'pointsHash' => $row['points_hash'],
				'distanceM' => (int)$row['distance_m'],
			];
		}
		return $byTrip;
	}

	/** @param StoredRoute $route */
	public function save(string $userId, string $tripId, string $scope, string $pointsHash, array $route): void {
		$encoded = json_encode($route, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
		$existingHash = $this->existingHash($userId, $tripId, $scope);

		if ($existingHash !== null) {
			if ($existingHash !== $pointsHash) {
				$this->pruneStaleScopes($userId, $tripId, $scope);
			}
			$this->updateRow($userId, $tripId, $scope, $pointsHash, $route['distanceM'], $encoded);
			return;
		}

		try {
			$qb = $this->connection->getQueryBuilder();
			$qb->insert(self::TABLE)
				->values([
					'user_id' => $qb->createNamedParameter($userId),
					'trip_id' => $qb->createNamedParameter($tripId),
					'scope' => $qb->createNamedParameter($scope),
					'points_hash' => $qb->createNamedParameter($pointsHash),
					'distance_m' => $qb->createNamedParameter($route['distanceM'], IQueryBuilder::PARAM_INT),
					'route' => $qb->createNamedParameter($encoded),
				])
				->executeStatement();
		} catch (DbException $e) {
			if ($e->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
			// Lost a race against a concurrent request for the same (user_id, trip_id, scope).
			$this->updateRow($userId, $tripId, $scope, $pointsHash, $route['distanceM'], $encoded);
		}
	}

	public function deleteByTrip(string $userId, string $tripId): void {
		$qb = $this->connection->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('trip_id', $qb->createNamedParameter($tripId)))
			->executeStatement();
	}

	/** @param list<string> $tripIds */
	public function deleteByTripIds(string $userId, array $tripIds): void {
		foreach (array_chunk(array_values(array_unique($tripIds)), self::BATCH) as $chunk) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete(self::TABLE)
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->in('trip_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
	}

	private function existingHash(string $userId, string $tripId, string $scope): ?string {
		$qb = $this->connection->getQueryBuilder();
		$result = $qb->select('points_hash')
			->from(self::TABLE)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('trip_id', $qb->createNamedParameter($tripId)))
			->andWhere($qb->expr()->eq('scope', $qb->createNamedParameter($scope)))
			->executeQuery();
		/** @var mixed $hash */
		$hash = $result->fetchOne();
		$result->closeCursor();
		return is_string($hash) ? $hash : null;
	}

	/**
	 * Drops sibling scopes that were computed from the previous set of points so editing a trip
	 * (or moving home) never leaves stale day or share routes behind.
	 */
	private function pruneStaleScopes(string $userId, string $tripId, string $scope): void {
		if ($scope === self::SCOPE_FULL) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete(self::TABLE)
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->eq('trip_id', $qb->createNamedParameter($tripId)))
				->andWhere($qb->expr()->neq('scope', $qb->createNamedParameter(self::SCOPE_FULL)))
				->executeStatement();
			return;
		}
		if ($scope === self::SCOPE_PUBLIC_FULL) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete(self::TABLE)
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->eq('trip_id', $qb->createNamedParameter($tripId)))
				->andWhere($qb->expr()->like('scope', $qb->createNamedParameter('public:day:%')))
				->executeStatement();
		}
	}

	private function updateRow(string $userId, string $tripId, string $scope, string $pointsHash, int $distanceM, string $encoded): void {
		$qb = $this->connection->getQueryBuilder();
		$qb->update(self::TABLE)
			->set('points_hash', $qb->createNamedParameter($pointsHash))
			->set('distance_m', $qb->createNamedParameter($distanceM, IQueryBuilder::PARAM_INT))
			->set('route', $qb->createNamedParameter($encoded))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('trip_id', $qb->createNamedParameter($tripId)))
			->andWhere($qb->expr()->eq('scope', $qb->createNamedParameter($scope)))
			->executeStatement();
	}

	/** @return StoredRoute|null */
	private static function decodeRoute(mixed $value): ?array {
		if (!is_array($value)) {
			return null;
		}
		/** @var mixed $distanceM */
		$distanceM = $value['distanceM'] ?? null;
		/** @var mixed $segments */
		$segments = $value['segments'] ?? null;
		/** @var mixed $legs */
		$legs = $value['legs'] ?? null;
		if (!is_int($distanceM) || !is_array($segments) || !array_is_list($segments) || !is_array($legs) || !array_is_list($legs)) {
			return null;
		}
		/** @var StoredRoute $route */
		$route = [
			'distanceM' => $distanceM,
			'segments' => $segments,
			'legs' => $legs,
		];
		if (($value['partial'] ?? false) === true) {
			$route['partial'] = true;
			if (is_array($value['resolvedRuns'] ?? null)) {
				/** @var array<int, ResolvedRouteRun> $resolvedRuns */
				$resolvedRuns = [];
				/** @var array<array-key, mixed> $rawRuns */
				$rawRuns = $value['resolvedRuns'];
				/** @var mixed $run */
				foreach ($rawRuns as $idx => $run) {
					if ((is_int($idx) || ctype_digit($idx)) && is_array($run)) {
						/** @var ResolvedRouteRun $run */
						$resolvedRuns[(int)$idx] = $run;
					}
				}
				$route['resolvedRuns'] = $resolvedRuns;
			}
		}
		return $route;
	}
}
