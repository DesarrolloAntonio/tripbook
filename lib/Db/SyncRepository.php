<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Finders shared by the repositories of syncable entities.
 *
 * @template T of object
 * @template-extends AssignedIdRepository<T>
 */
abstract class SyncRepository extends AssignedIdRepository {
	/**
	 * Finds a row owned by the user, tombstones included.
	 *
	 * @return T|null
	 * @psalm-suppress PossiblyUnusedMethod used by later tasks
	 */
	public function findOwned(string $userId, string $id): ?object {
		try {
			return $this->findOneBy(['id' => $id, 'userId' => $userId]);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * Rows of the user with version > $cursor ordered by version ASC, tombstones included.
	 *
	 * The ORM criteria cannot express ">", so the ids are selected with a small query and the
	 * entities are then hydrated by the ORM.
	 *
	 * @return list<T>
	 * @psalm-suppress PossiblyUnusedMethod used by later tasks
	 */
	public function findChangedSince(string $userId, int $cursor, int $limit): array {
		if ($limit <= 0) {
			return [];
		}

		$qb = $this->connection->getQueryBuilder();
		$qb->select('id')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->gt('version', $qb->createNamedParameter($cursor, IQueryBuilder::PARAM_INT)))
			->orderBy('version', 'ASC')
			->addOrderBy('id', 'ASC')
			->setMaxResults($limit);
		$result = $qb->executeQuery();
		$ids = array_map(strval(...), $result->fetchFirstColumn());
		$result->closeCursor();
		if ($ids === []) {
			return [];
		}

		$byId = [];
		foreach ($this->findBy(['userId' => $userId, 'id' => $ids]) as $entity) {
			/** @psalm-suppress MixedPropertyFetch every syncable entity has an id */
			$byId[(string)$entity->id] = $entity;
		}

		$ordered = [];
		foreach ($ids as $id) {
			if (isset($byId[$id])) {
				$ordered[] = $byId[$id];
			}
		}

		return $ordered;
	}
}
