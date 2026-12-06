<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\ORM\Repository;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * @template-extends Repository<Travel>
 */
final class TravelRepository extends Repository {
	use ChangedKeys;

	public const string entityClass = Travel::class;

	/**
	 * Keys (version, placeId as id) of the user's travel rows after ($afterVersion, $afterPlaceId)
	 * with version <= $upTo. See ChangedKeys::changedKeys().
	 *
	 * @return list<array{version: int, id: string}>
	 */
	public function findChangedKeys(string $userId, int $afterVersion, ?string $afterPlaceId, int $upTo, int $limit): array {
		return $this->changedKeys('place_id', $userId, $afterVersion, $afterPlaceId, $upTo, $limit);
	}

	/**
	 * Travel rows of the user for the given places, keyed by placeId. IN lists of at most
	 * MAX_BATCH.
	 *
	 * @param list<string> $placeIds
	 * @return array<string, Travel>
	 */
	public function findByPlaceIds(string $userId, array $placeIds): array {
		$byPlace = [];
		foreach (array_chunk(array_values(array_unique($placeIds)), self::MAX_BATCH) as $chunk) {
			foreach ($this->findBy(['userId' => $userId, 'placeId' => $chunk]) as $travel) {
				$byPlace[$travel->placeId] = $travel;
			}
		}
		return $byPlace;
	}

	/**
	 * Forgets every drive of the user, to be computed again: they were measured from a home
	 * that is no more. Should the calculation get lost, the daily retry finds them unfinished.
	 */
	public function markAllPending(string $userId, int $version): void {
		$qb = $this->connection->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('status', $qb->createNamedParameter(Travel::PENDING))
			->set('duration_s', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
			->set('distance_m', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
			->set('version', $qb->createNamedParameter($version, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->neq('status', $qb->createNamedParameter(Travel::PENDING)))
			->executeStatement();
	}

	/** @return list<string> ids of the users with travel rows in status failed or pending */
	public function findUserIdsWithUnfinished(): array {
		$qb = $this->connection->getQueryBuilder();
		$qb->selectDistinct('user_id')
			->from($this->getTableName())
			->where($qb->expr()->in('status', $qb->createNamedParameter(Travel::UNFINISHED, IQueryBuilder::PARAM_STR_ARRAY)));
		$result = $qb->executeQuery();
		$userIds = array_map(strval(...), $result->fetchFirstColumn());
		$result->closeCursor();
		return $userIds;
	}

	/** @return list<string> ids of the user's places whose travel failed or never finished */
	public function findUnfinishedPlaceIds(string $userId): array {
		$qb = $this->connection->getQueryBuilder();
		$qb->select('place_id')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->in('status', $qb->createNamedParameter(Travel::UNFINISHED, IQueryBuilder::PARAM_STR_ARRAY)));
		$result = $qb->executeQuery();
		$placeIds = array_map(strval(...), $result->fetchFirstColumn());
		$result->closeCursor();
		return $placeIds;
	}
}
