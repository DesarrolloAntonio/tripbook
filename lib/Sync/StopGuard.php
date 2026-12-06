<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\TripRepository;

/**
 * A stop is created in a live trip of the user (its trip never changes: StopValidator).
 */
final class StopGuard implements MutationGuard {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
	) {
	}

	#[\Override]
	public function check(string $userId, string $id, array $fields, ?SyncEntity $current): ?ApplyResult {
		if ($current !== null) {
			return null;
		}
		$trip = $this->trips->findOwned($userId, (string)($fields['tripId'] ?? ''));
		return $trip === null || $trip->deleted ? ApplyResult::rejected(ApplyResult::REASON_NOT_FOUND) : null;
	}
}
