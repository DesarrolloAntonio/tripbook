<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\TripBookingRepository;
use OCA\Tripbook\Db\TripExpense;
use OCA\Tripbook\Db\TripExpenseRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Service\PhotoFiles;

/**
 * Enforces expense invariants that require DB or Nextcloud Files access:
 * - On create: trip must belong to the user and be live; max 1000 live expenses per trip.
 * - Optional `bookingId` must belong to the same user and live trip.
 * - Any newly added `fileIds` must exist in the user's own Files (already-linked missing files
 *   remain accepted so edits to other fields are not blocked).
 */
final class ExpenseGuard implements MutationGuard {
	public const int MAX_EXPENSES_PER_TRIP = 1000;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
		private readonly TripBookingRepository $bookings,
		private readonly TripExpenseRepository $expenses,
		private readonly PhotoFiles $files,
	) {
	}

	#[\Override]
	public function check(string $userId, string $id, array $fields, ?SyncEntity $current): ?ApplyResult {
		$tripId = $current instanceof TripExpense ? $current->tripId : (string)($fields['tripId'] ?? '');
		if ($current === null) {
			$trip = $this->trips->findOwned($userId, $tripId);
			if ($trip === null || $trip->deleted) {
				return ApplyResult::rejected(ApplyResult::REASON_NOT_FOUND);
			}
			if ($this->expenses->countLiveByTrip($userId, $tripId) >= self::MAX_EXPENSES_PER_TRIP) {
				return ApplyResult::invalid(['tripId' => 'cannot have more than ' . self::MAX_EXPENSES_PER_TRIP . ' expenses']);
			}
		}

		/** @psalm-suppress MixedAssignment */
		$bookingId = $fields['bookingId'] ?? null;
		if (is_string($bookingId) && (!$current instanceof TripExpense || $current->bookingId !== $bookingId)) {
			$booking = $this->bookings->findOwnedInTrip($userId, $tripId, $bookingId);
			if ($booking === null) {
				return ApplyResult::invalid(['bookingId' => 'must be a booking of the same trip']);
			}
		}

		if (array_key_exists('fileIds', $fields) && is_array($fields['fileIds'])) {
			$existing = $current instanceof TripExpense ? $current->fileIds : [];
			/** @var mixed $fileId */
			foreach ($fields['fileIds'] as $fileId) {
				if (!is_int($fileId)) {
					continue;
				}
				if (in_array($fileId, $existing, true)) {
					continue;
				}
				if ($this->files->find($userId, $fileId) === null) {
					return ApplyResult::invalid(['fileIds' => 'file ' . $fileId . ' not found in your Files']);
				}
			}
		}

		return null;
	}
}
