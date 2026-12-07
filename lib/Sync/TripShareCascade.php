<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripShareRepository;

/**
 * Revokes the public share link of a trip when the trip is deleted.
 */
final class TripShareCascade implements DeleteCascade {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripShareRepository $shares,
	) {
	}

	#[\Override]
	public function afterDelete(string $userId, SyncEntity $deleted, int $version): void {
		if ($deleted instanceof Trip) {
			$this->shares->deleteByTrip($userId, $deleted->id);
		}
	}
}
