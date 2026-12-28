<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\ChecklistItemRepository;
use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\TripRepository;

/**
 * A checklist item is created in a live trip of the user (its tripId never changes:
 * ChecklistItemValidator) and each trip holds at most MAX_ITEMS_PER_TRIP live items.
 */
final class ChecklistItemGuard implements MutationGuard {
	public const int MAX_ITEMS_PER_TRIP = 500;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
		private readonly ChecklistItemRepository $items,
	) {
	}

	#[\Override]
	public function check(string $userId, string $id, array $fields, ?SyncEntity $current): ?ApplyResult {
		if ($current !== null) {
			return null;
		}
		$tripId = (string)($fields['tripId'] ?? '');
		$trip = $this->trips->findOwned($userId, $tripId);
		if ($trip === null || $trip->deleted) {
			return ApplyResult::rejected(ApplyResult::REASON_NOT_FOUND);
		}
		if ($this->items->countLiveByTrip($userId, $tripId) >= self::MAX_ITEMS_PER_TRIP) {
			return ApplyResult::invalid(['tripId' => 'cannot have more than ' . self::MAX_ITEMS_PER_TRIP . ' checklist items']);
		}
		return null;
	}
}
