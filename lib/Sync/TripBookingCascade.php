<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripBookingRepository;

/**
 * Tombstones a trip's live bookings when the trip is deleted, stamping them with the same
 * version so synced clients see the deletions in `/sync/pull`. Attached files in Nextcloud Files
 * are strictly zero-copy and are never touched or deleted.
 */
final class TripBookingCascade implements DeleteCascade {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripBookingRepository $bookings,
		private readonly RowStamper $stamper,
	) {
	}

	#[\Override]
	public function afterDelete(string $userId, SyncEntity $deleted, int $version): void {
		if (!$deleted instanceof Trip) {
			return;
		}
		foreach ($this->bookings->findLiveByTrip($userId, $deleted->id) as $booking) {
			$booking->deleted = true;
			$this->stamper->stamp($booking, $version);
			$this->bookings->update($booking);
		}
	}
}
