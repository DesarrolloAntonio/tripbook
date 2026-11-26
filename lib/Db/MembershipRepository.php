<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * @template-extends SyncRepository<Membership>
 */
final class MembershipRepository extends SyncRepository {
	public const string entityClass = Membership::class;

	/**
	 * @return list<Membership> tombstones included
	 */
	public function findByPlace(string $userId, string $placeId): array {
		return iterator_to_array($this->findBy(['userId' => $userId, 'placeId' => $placeId]), false);
	}

	/**
	 * @return list<Membership> tombstones included
	 */
	public function findByCollection(string $userId, string $collectionId): array {
		return iterator_to_array($this->findBy(['userId' => $userId, 'collectionId' => $collectionId]), false);
	}

	/**
	 * The live membership of the pair. Tombstones are ignored: the pair index is not unique
	 * (see Version1000Date20261202000000), so a pair may have any number of tombstones.
	 */
	public function findLivePair(string $userId, string $placeId, string $collectionId): ?Membership {
		foreach ($this->findBy(['userId' => $userId, 'placeId' => $placeId, 'collectionId' => $collectionId]) as $membership) {
			if (!$membership->deleted) {
				return $membership;
			}
		}
		return null;
	}

	/** @return array<string, int> number of live memberships of the user per collection id */
	public function countByCollection(string $userId): array {
		$qb = $this->connection->getQueryBuilder();
		$qb->select('collection_id')
			->selectAlias($qb->func()->count('*'), 'total')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->groupBy('collection_id');
		$counts = [];
		$result = $qb->executeQuery();
		while (($row = $result->fetchAssociative()) !== false) {
			$counts[(string)$row['collection_id']] = (int)$row['total'];
		}
		$result->closeCursor();
		return $counts;
	}

	/**
	 * The user's live memberships, optionally of one place and/or collection, ordered by id
	 * (UUID v7: creation order), one page.
	 *
	 * @return list<Membership>
	 */
	public function search(string $userId, ?string $placeId, ?string $collectionId, int $limit, int $offset): array {
		$qb = $this->connection->getQueryBuilder();
		$qb->select('id')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->orderBy('id', 'ASC')
			->setFirstResult($offset)
			->setMaxResults($limit);
		if ($placeId !== null) {
			$qb->andWhere($qb->expr()->eq('place_id', $qb->createNamedParameter($placeId)));
		}
		if ($collectionId !== null) {
			$qb->andWhere($qb->expr()->eq('collection_id', $qb->createNamedParameter($collectionId)));
		}
		$result = $qb->executeQuery();
		$ids = array_map(strval(...), $result->fetchFirstColumn());
		$result->closeCursor();
		return $this->findInOrder($userId, $ids);
	}
}
