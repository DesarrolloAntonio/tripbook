<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * @template-extends SyncRepository<Stop>
 */
final class StopRepository extends SyncRepository {
	public const string entityClass = Stop::class;

	/** @return list<Stop> the trip's live stops, ordered by id */
	public function findLiveByTrip(string $userId, string $tripId): array {
		return $this->findLiveBy(['userId' => $userId, 'tripId' => $tripId]);
	}

	/** @return list<Stop> the live stops linked to the place (confirmed or rejected), ordered by id */
	public function findLiveByPlace(string $userId, string $placeId): array {
		return $this->findLiveBy(['userId' => $userId, 'placeId' => $placeId]);
	}

	/**
	 * How many live stops each of the user's trips has. Trips without live stops are absent.
	 *
	 * @return array<string, int> by trip id
	 */
	public function countsByTrip(string $userId): array {
		$qb = $this->connection->getQueryBuilder();
		$qb->select('trip_id')
			->selectAlias($qb->func()->count('*'), 'stop_count')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->groupBy('trip_id');
		$result = $qb->executeQuery();
		$counts = [];
		while (($row = $result->fetchAssociative()) !== false) {
			$counts[(string)$row['trip_id']] = (int)$row['stop_count'];
		}
		$result->closeCursor();
		return $counts;
	}

	/**
	 * @param array<string, string> $criteria
	 * @return list<Stop>
	 */
	private function findLiveBy(array $criteria): array {
		return array_values(array_filter(
			iterator_to_array($this->findBy($criteria, ['id' => \SortDirection::Ascending]), false),
			static fn (Stop $stop): bool => !$stop->deleted,
		));
	}
}
