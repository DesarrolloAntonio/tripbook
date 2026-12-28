<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\ChecklistItemRepository;
use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\Trip;

/**
 * Deletes the checklist items of a trip when the trip is deleted.
 */
final class TripChecklistCascade implements DeleteCascade {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly ChecklistItemRepository $checklists,
	) {
	}

	#[\Override]
	public function afterDelete(string $userId, SyncEntity $deleted, int $version): void {
		if ($deleted instanceof Trip) {
			$this->checklists->deleteByTrip($userId, $deleted->id);
		}
	}
}
