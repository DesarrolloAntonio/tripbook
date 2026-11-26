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
	use ChangedKeys;

	/**
	 * Finds a row owned by the user, tombstones included.
	 *
	 * @return T|null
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

	/**
	 * Keys (version, id) of the user's rows after ($afterVersion, $afterId) with version <= $upTo,
	 * tombstones included. See ChangedKeys::changedKeys().
	 *
	 * @return list<array{version: int, id: string}>
	 */
	public function findChangedKeys(string $userId, int $afterVersion, ?string $afterId, int $upTo, int $limit): array {
		return $this->changedKeys('id', $userId, $afterVersion, $afterId, $upTo, $limit);
	}

	/**
	 * Rows of the user with the given ids, tombstones included, keyed by id. Ids that do not
	 * exist (or belong to another user) are absent. Queried in IN lists of at most MAX_BATCH.
	 *
	 * @param list<string> $ids
	 * @return array<string, T>
	 */
	public function findOwnedByIds(string $userId, array $ids): array {
		$byId = [];
		foreach (array_chunk(array_values(array_unique($ids)), self::MAX_BATCH) as $chunk) {
			foreach ($this->findBy(['userId' => $userId, 'id' => $chunk]) as $entity) {
				/** @psalm-suppress MixedPropertyFetch every syncable entity has an id */
				$byId[(string)$entity->id] = $entity;
			}
		}
		return $byId;
	}

	/**
	 * Rows of the user with the given ids, in the order of $ids (ids that vanished are skipped).
	 *
	 * @param list<string> $ids
	 * @return list<T>
	 */
	protected function findInOrder(string $userId, array $ids): array {
		$byId = $this->findOwnedByIds($userId, $ids);
		$ordered = [];
		foreach ($ids as $id) {
			if (isset($byId[$id])) {
				$ordered[] = $byId[$id];
			}
		}
		return $ordered;
	}
}
