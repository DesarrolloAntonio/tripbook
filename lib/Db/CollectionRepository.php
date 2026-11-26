<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * @template-extends SyncRepository<Collection>
 */
final class CollectionRepository extends SyncRepository {
	public const string entityClass = Collection::class;

	/**
	 * The user's live collections ordered by name then id, one page. $search is a
	 * case-insensitive substring of the name or description.
	 *
	 * @return list<Collection>
	 */
	public function search(string $userId, ?string $search, int $limit, int $offset): array {
		$qb = $this->connection->getQueryBuilder();
		$qb->select('id')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->orderBy('name', 'ASC')
			->addOrderBy('id', 'ASC')
			->setFirstResult($offset)
			->setMaxResults($limit);
		if ($search !== null && $search !== '') {
			$pattern = $qb->createNamedParameter('%' . $this->connection->escapeLikeParameter($search) . '%');
			$qb->andWhere($qb->expr()->orX(
				$qb->expr()->iLike('name', $pattern),
				$qb->expr()->iLike('description', $pattern),
			));
		}
		$result = $qb->executeQuery();
		$ids = array_map(strval(...), $result->fetchFirstColumn());
		$result->closeCursor();
		return $this->findInOrder($userId, $ids);
	}
}
