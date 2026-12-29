<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripBooking;
use OCA\Tripbook\Db\TripExpenseRepository;

/**
 * Expense delete cascades:
 * - Deleting a trip tombstones its live expenses in the same version (never touches Files).
 * - Deleting a booking clears `bookingId` on any live expenses that linked to it.
 */
final class TripExpenseCascade implements DeleteCascade {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripExpenseRepository $expenses,
		private readonly RowStamper $stamper,
	) {
	}

	#[\Override]
	public function afterDelete(string $userId, SyncEntity $deleted, int $version): void {
		if ($deleted instanceof Trip) {
			foreach ($this->expenses->findLiveByTrip($userId, $deleted->id) as $expense) {
				$expense->deleted = true;
				$this->stamper->stamp($expense, $version);
				$this->expenses->update($expense);
			}
		} elseif ($deleted instanceof TripBooking) {
			foreach ($this->expenses->findLiveByBooking($userId, $deleted->id) as $expense) {
				$expense->bookingId = null;
				$this->stamper->stamp($expense, $version, ['bookingId']);
				$this->expenses->update($expense);
			}
		}
	}
}
