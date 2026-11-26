<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * @template-extends SyncRepository<Place>
 */
final class PlaceRepository extends SyncRepository {
	public const string entityClass = Place::class;

	/**
	 * The user's live places matching the filter, ordered by name then id, one page.
	 *
	 * The database does every filter and the paging except the tag: `tags` is a JSON column
	 * with no portable "contains", so with a tag filter the (otherwise filtered) rows are
	 * read as id + tags, matched in PHP, and only then cut into the page, which keeps pages
	 * full and offsets exact.
	 *
	 * @return list<Place>
	 */
	public function search(string $userId, PlaceFilter $filter): array {
		$qb = $this->connection->getQueryBuilder();
		$qb->select('p.id')
			->from($this->getTableName(), 'p')
			->where($qb->expr()->eq('p.user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('p.deleted', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->orderBy('p.name', 'ASC')
			->addOrderBy('p.id', 'ASC');
		if ($filter->category !== null) {
			$qb->andWhere($qb->expr()->eq('p.category', $qb->createNamedParameter($filter->category)));
		}
		if ($filter->status !== null) {
			$qb->andWhere($qb->expr()->eq('p.status', $qb->createNamedParameter($filter->status)));
		}
		if ($filter->collectionId !== null) {
			// At most one live membership per pair, so the join does not duplicate places.
			$qb->innerJoin('p', 'tripbook_memberships', 'm', $qb->expr()->andX(
				$qb->expr()->eq('m.place_id', 'p.id'),
				$qb->expr()->eq('m.user_id', 'p.user_id'),
				$qb->expr()->eq('m.collection_id', $qb->createNamedParameter($filter->collectionId)),
				$qb->expr()->eq('m.deleted', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)),
			));
		}
		if ($filter->search !== null && $filter->search !== '') {
			$pattern = $qb->createNamedParameter('%' . $this->connection->escapeLikeParameter($filter->search) . '%');
			$qb->andWhere($qb->expr()->orX(
				$qb->expr()->iLike('p.name', $pattern),
				$qb->expr()->iLike('p.location_text', $pattern),
				$qb->expr()->iLike('p.description', $pattern),
			));
		}

		if ($filter->tag === null) {
			$qb->setFirstResult($filter->offset)->setMaxResults($filter->limit);
			$result = $qb->executeQuery();
			$ids = array_map(strval(...), $result->fetchFirstColumn());
			$result->closeCursor();
			return $this->findInOrder($userId, $ids);
		}

		$qb->addSelect('p.tags');
		$wanted = mb_strtolower($filter->tag);
		$ids = [];
		$result = $qb->executeQuery();
		while (($row = $result->fetchAssociative()) !== false) {
			if (in_array($wanted, self::tagsOf($row['tags'] ?? null), true)) {
				$ids[] = (string)$row['id'];
			}
		}
		$result->closeCursor();
		return $this->findInOrder($userId, array_slice($ids, $filter->offset, $filter->limit));
	}

	/** @return list<string> lowercased tags of a raw `tags` column value */
	private static function tagsOf(mixed $raw): array {
		/** @var mixed $decoded */
		$decoded = is_string($raw) ? json_decode($raw, true) : null;
		if (!is_array($decoded)) {
			return [];
		}
		$tags = [];
		/** @var mixed $tag */
		foreach ($decoded as $tag) {
			if (is_string($tag)) {
				$tags[] = mb_strtolower($tag);
			}
		}
		return $tags;
	}
}
