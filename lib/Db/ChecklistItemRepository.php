<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * @template-extends SyncRepository<ChecklistItem>
 */
final class ChecklistItemRepository extends SyncRepository {
	public const string entityClass = ChecklistItem::class;

	/** @return list<ChecklistItem> */
	public function findLiveByTrip(string $userId, string $tripId): array {
		$items = array_values(array_filter(
			iterator_to_array($this->findBy(['userId' => $userId, 'tripId' => $tripId]), false),
			static fn (ChecklistItem $item): bool => !$item->deleted,
		));
		usort($items, static fn (ChecklistItem $a, ChecklistItem $b): int => [$a->position, $a->createdAt, $a->id] <=> [$b->position, $b->createdAt, $b->id]);
		return $items;
	}

	public function findOwnedInTrip(string $userId, string $tripId, string $itemId): ?ChecklistItem {
		$item = $this->findOwned($userId, $itemId);
		if ($item === null || $item->deleted || $item->tripId !== $tripId) {
			return null;
		}
		return $item;
	}

	public function countLiveByTrip(string $userId, string $tripId): int {
		$qb = $this->connection->getQueryBuilder();
		$qb->select($qb->func()->count('*'))
			->from($this->getTableName())
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->andWhere($qb->expr()->eq('trip_id', $qb->createNamedParameter($tripId)))
			->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}
}
