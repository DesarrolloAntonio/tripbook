<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\ChecklistItemRepository;
use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\Trip;

/**
 * Tombstones a trip's live checklist items when the trip is deleted, stamping them with the
 * same version so synced clients see the deletions in `/sync/pull`.
 */
final class TripChecklistCascade implements DeleteCascade {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly ChecklistItemRepository $items,
		private readonly RowStamper $stamper,
	) {
	}

	#[\Override]
	public function afterDelete(string $userId, SyncEntity $deleted, int $version): void {
		if (!$deleted instanceof Trip) {
			return;
		}
		foreach ($this->items->findLiveByTrip($userId, $deleted->id) as $item) {
			$item->deleted = true;
			$this->stamper->stamp($item, $version);
			$this->items->update($item);
		}
	}
}
