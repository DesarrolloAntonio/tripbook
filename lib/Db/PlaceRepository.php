<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;

/**
 * @template-extends SyncRepository<Place>
 */
final class PlaceRepository extends SyncRepository {
	public const string entityClass = Place::class;

	/**
	 * The user's live places matching the filter, in the filter's order (ties: by id), one page.
	 *
	 * The database does every filter and the paging except the tag: `tags` is a JSON column
	 * with no portable "contains", so with a tag filter the (otherwise filtered) rows are
	 * read as id + tags, matched in PHP, and only then cut into the page, which keeps pages
	 * full and offsets exact.
	 *
	 * @return list<PlaceListRow>
	 */
	public function search(string $userId, PlaceFilter $filter): array {
		$qb = $this->filteredQuery($userId, $filter);
		if ($filter->maxDriveSeconds !== null) {
			$qb->andWhere($qb->expr()->lte('t.duration_s', $qb->createNamedParameter($filter->maxDriveSeconds, IQueryBuilder::PARAM_INT)));
		}
		$this->applyOrder($qb, $filter);

		if ($filter->tag === null) {
			$qb->setFirstResult($filter->offset)->setMaxResults($filter->limit);
			$rows = $this->fetchRows($qb);
		} else {
			$rows = array_slice($this->fetchRowsWithTag($qb, $filter->tag), $filter->offset, $filter->limit);
		}

		$placesById = $this->findOwnedByIds($userId, array_map(static fn (array $row): string => (string)$row['id'], $rows));
		$listRows = [];
		foreach ($rows as $row) {
			$place = $placesById[(string)$row['id']] ?? null;
			if ($place !== null) {
				$listRows[] = new PlaceListRow($place, self::intOrNull($row['duration_s']), self::intOrNull($row['distance_m']), self::stringOrNull($row['travel_status']));
			}
		}
		return $listRows;
	}

	/**
	 * How many places match the filter except `maxDriveSeconds` and have no drive time: the
	 * places that a `maxDriveSeconds` limit hides only because their time is unknown.
	 */
	public function countWithoutDriveTime(string $userId, PlaceFilter $filter): int {
		$qb = $this->filteredQuery($userId, $filter);
		$qb->andWhere($qb->expr()->isNull('t.duration_s'));
		if ($filter->tag !== null) {
			return count($this->fetchRowsWithTag($qb, $filter->tag));
		}
		$qb->select($qb->func()->count('*'));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	/** @return list<list<string>> the tags of each live place of the user, spelled as stored */
	public function findTagLists(string $userId): array {
		$qb = $this->connection->getQueryBuilder();
		$qb->select('tags')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)));
		$result = $qb->executeQuery();
		$lists = array_map(self::tagsOf(...), $result->fetchFirstColumn());
		$result->closeCursor();
		return $lists;
	}

	/** @return list<Place> the user's live places carrying $tag, compared ignoring case */
	public function findLiveWithTag(string $userId, string $tag): array {
		$wanted = mb_strtolower($tag);
		return array_values(array_filter(
			$this->findAllLive($userId),
			static fn (Place $place): bool => in_array($wanted, array_map(mb_strtolower(...), $place->tags), true),
		));
	}

	/** @return list<Place> the user's live places in this category */
	public function findLiveByCategory(string $userId, string $category): array {
		return array_values(array_filter(
			iterator_to_array($this->findBy(['userId' => $userId, 'category' => $category]), false),
			static fn (Place $place): bool => !$place->deleted,
		));
	}

	/** @return array<string, int> number of live places of the user per status */
	public function countByStatus(string $userId): array {
		return $this->countGroupedBy($userId, 'status');
	}

	/** @return array<string, int> number of live places of the user per category */
	public function countByCategory(string $userId): array {
		return $this->countGroupedBy($userId, 'category');
	}

	/**
	 * Selects the id and travel columns of the user's live places that pass every filter except
	 * the drive limit and the paging. Joins the user's travel row as `t` (absent for places
	 * never calculated).
	 */
	private function filteredQuery(string $userId, PlaceFilter $filter): IQueryBuilder {
		$qb = $this->connection->getQueryBuilder();
		$qb->select('p.id', 't.duration_s', 't.distance_m')
			->selectAlias('t.status', 'travel_status')
			->from($this->getTableName(), 'p')
			->leftJoin('p', 'tripbook_travel', 't', $qb->expr()->andX(
				$qb->expr()->eq('t.place_id', 'p.id'),
				$qb->expr()->eq('t.user_id', 'p.user_id'),
			))
			->where($qb->expr()->eq('p.user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('p.deleted', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)));
		if ($filter->category !== null) {
			$qb->andWhere($qb->expr()->eq('p.category', $qb->createNamedParameter($filter->category)));
		}
		if ($filter->status !== null) {
			$qb->andWhere($qb->expr()->eq('p.status', $qb->createNamedParameter($filter->status)));
		}
		if ($filter->minRating !== null) {
			$qb->andWhere($qb->expr()->gte('p.rating', $qb->createNamedParameter($filter->minRating, IQueryBuilder::PARAM_INT)));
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
		return $qb;
	}

	/** Orders by the filter's sort, unknown ratings and drive times last, ties by id. */
	private function applyOrder(IQueryBuilder $qb, PlaceFilter $filter): void {
		$direction = $filter->order === PlaceFilter::DESC ? 'DESC' : 'ASC';
		switch ($filter->sort) {
			case PlaceFilter::SORT_UPDATED:
				$qb->orderBy('p.updated_at', $direction);
				break;
			case PlaceFilter::SORT_RATING:
				$qb->orderBy($this->nullsLast('p.rating'))->addOrderBy('p.rating', $direction);
				break;
			case PlaceFilter::SORT_TRAVEL:
				$qb->orderBy($this->nullsLast('t.duration_s'))->addOrderBy('t.duration_s', $direction);
				break;
			default:
				$qb->orderBy('p.name', $direction);
		}
		$qb->addOrderBy('p.id', 'ASC');
	}

	/** Sort key that is 1 for NULL and 0 otherwise (NULLS LAST is not portable). */
	private function nullsLast(string $column): IQueryFunction {
		return $this->connection->getQueryBuilder()->createFunction('CASE WHEN ' . $column . ' IS NULL THEN 1 ELSE 0 END');
	}

	/**
	 * The rows of $qb (see filteredQuery) whose tags include $tag, in query order.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function fetchRowsWithTag(IQueryBuilder $qb, string $tag): array {
		$qb->addSelect('p.tags');
		$wanted = mb_strtolower($tag);
		return array_values(array_filter(
			$this->fetchRows($qb),
			static fn (array $row): bool => in_array($wanted, array_map(mb_strtolower(...), self::tagsOf($row['tags'] ?? null)), true),
		));
	}

	/** @return list<array<string, mixed>> */
	private function fetchRows(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$rows = $result->fetchAllAssociative();
		$result->closeCursor();
		return $rows;
	}

	private static function intOrNull(mixed $value): ?int {
		return $value === null ? null : (int)$value;
	}

	private static function stringOrNull(mixed $value): ?string {
		return $value === null ? null : (string)$value;
	}

	/**
	 * @param 'status'|'category' $column
	 * @return array<string, int>
	 */
	private function countGroupedBy(string $userId, string $column): array {
		$qb = $this->connection->getQueryBuilder();
		$qb->select($column)
			->selectAlias($qb->func()->count('*'), 'total')
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->groupBy($column);
		$counts = [];
		$result = $qb->executeQuery();
		while (($row = $result->fetchAssociative()) !== false) {
			$counts[(string)$row[$column]] = (int)$row['total'];
		}
		$result->closeCursor();
		return $counts;
	}

	/** @return list<string> the tags of a raw `tags` column value, spelled as stored */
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
				$tags[] = $tag;
			}
		}
		return $tags;
	}
}
