<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\Db\DoesNotExistException;

/**
 * @template-extends AssignedIdRepository<ChecklistItem>
 */
final class ChecklistItemRepository extends AssignedIdRepository {
	public const string entityClass = ChecklistItem::class;

	/** @return list<ChecklistItem> */
	public function findByTrip(string $userId, string $tripId): array {
		$items = iterator_to_array($this->findBy(['userId' => $userId, 'tripId' => $tripId]), false);
		usort($items, static fn (ChecklistItem $a, ChecklistItem $b): int => [$a->position, $a->createdAt, $a->id] <=> [$b->position, $b->createdAt, $b->id]);
		return $items;
	}

	public function findOwned(string $userId, string $tripId, string $itemId): ?ChecklistItem {
		try {
			return $this->findOneBy(['id' => $itemId, 'userId' => $userId, 'tripId' => $tripId]);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	public function deleteByTrip(string $userId, string $tripId): void {
		foreach ($this->findBy(['userId' => $userId, 'tripId' => $tripId]) as $item) {
			$this->delete($item);
		}
	}
}
