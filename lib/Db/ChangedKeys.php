<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Keyset query over (version, key) used by pull: one cheap query that only reads the two
 * columns, so a page can be planned before any entity is hydrated.
 *
 * Needs the repository's $connection and getTableName().
 */
trait ChangedKeys {
	/** Upper bound of every IN list and of every key page (Oracle limit). */
	public const int MAX_BATCH = 1000;

	/**
	 * Keys of the user's rows positioned after ($afterVersion, $afterKey) and with
	 * version <= $upTo, ordered by version ASC then key ASC.
	 *
	 * With $afterKey null: version > $afterVersion. Otherwise: version > $afterVersion, or
	 * version = $afterVersion and key > $afterKey. $limit is clamped to 1..MAX_BATCH.
	 *
	 * @return list<array{version: int, id: string}>
	 */
	protected function changedKeys(string $keyColumn, string $userId, int $afterVersion, ?string $afterKey, int $upTo, int $limit): array {
		$limit = max(1, min(self::MAX_BATCH, $limit));
		$qb = $this->connection->getQueryBuilder();
		$after = $qb->expr()->gt('version', $qb->createNamedParameter($afterVersion, IQueryBuilder::PARAM_INT));
		if ($afterKey !== null) {
			$after = $qb->expr()->orX(
				$after,
				$qb->expr()->andX(
					$qb->expr()->eq('version', $qb->createNamedParameter($afterVersion, IQueryBuilder::PARAM_INT)),
					$qb->expr()->gt($keyColumn, $qb->createNamedParameter($afterKey)),
				),
			);
		}
		$qb->select('version', $keyColumn)
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($after)
			->andWhere($qb->expr()->lte('version', $qb->createNamedParameter($upTo, IQueryBuilder::PARAM_INT)))
			->orderBy('version', 'ASC')
			->addOrderBy($keyColumn, 'ASC')
			->setMaxResults($limit);
		$result = $qb->executeQuery();
		$keys = [];
		foreach ($result->fetchAllAssociative() as $row) {
			$keys[] = ['version' => (int)$row['version'], 'id' => (string)$row[$keyColumn]];
		}
		$result->closeCursor();
		return $keys;
	}
}
