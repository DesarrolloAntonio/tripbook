<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\TripPhoto;

/**
 * A trip photo's stop is null or a live stop of the photo's own trip.
 */
final class TripPhotoGuard implements MutationGuard {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly StopRepository $stops,
	) {
	}

	#[\Override]
	public function check(string $userId, string $id, array $fields, ?SyncEntity $current): ?ApplyResult {
		$stopId = $fields['stopId'] ?? null;
		if (!is_string($stopId) || !$current instanceof TripPhoto || $current->stopId === $stopId) {
			return null; // absent, null or unchanged (shape checked by TripPhotoValidator)
		}
		$stop = $this->stops->findOwned($userId, $stopId);
		if ($stop !== null && !$stop->deleted && $stop->tripId === $current->tripId) {
			return null;
		}
		return ApplyResult::invalid(['stopId' => 'must be a stop of the same trip']);
	}
}
