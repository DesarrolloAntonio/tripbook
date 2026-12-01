<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * @template-extends SyncRepository<Category>
 */
final class CategoryRepository extends SyncRepository {
	public const string entityClass = Category::class;

	/**
	 * The user's live categories ordered by name then id, one page.
	 *
	 * @return list<Category>
	 */
	public function page(string $userId, int $limit, int $offset): array {
		$qb = $this->connection->getQueryBuilder();
		$qb->select('id')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->orderBy('name', 'ASC')
			->addOrderBy('id', 'ASC')
			->setFirstResult($offset)
			->setMaxResults($limit);
		$result = $qb->executeQuery();
		$ids = array_map(strval(...), $result->fetchFirstColumn());
		$result->closeCursor();
		return $this->findInOrder($userId, $ids);
	}
}
