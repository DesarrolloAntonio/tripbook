<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\TripRepository;

/**
 * A stop is created in a live trip of the user (its trip never changes: StopValidator).
 */
final class StopGuard implements MutationGuard {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
		private readonly PlaceRepository $places,
	) {
	}

	#[\Override]
	public function check(string $userId, string $id, array $fields, ?SyncEntity $current): ?ApplyResult {
		$known = ($current !== null || $this->isLive($this->trips->findOwned($userId, (string)($fields['tripId'] ?? ''))))
			&& (($fields['placeId'] ?? null) === null || $this->isLive($this->places->findOwned($userId, (string)$fields['placeId'])));
		return $known ? null : ApplyResult::rejected(ApplyResult::REASON_NOT_FOUND);
	}

	private function isLive(?SyncEntity $row): bool {
		return $row !== null && !$row->deleted;
	}
}
