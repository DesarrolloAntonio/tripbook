<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\TripBooking;
use OCA\Tripbook\Db\TripBookingRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Service\PhotoFiles;

/**
 * Enforces booking invariants that require DB or Nextcloud Files access:
 * - On create: trip must belong to the user and be live; max 200 live bookings per trip.
 * - On create/update: any newly added `fileIds` must exist in the user's own Files. Already
 *   linked `fileIds` that have since disappeared from Files remain accepted so edits to other
 *   fields are not blocked.
 */
final class BookingGuard implements MutationGuard {
	public const int MAX_BOOKINGS_PER_TRIP = 200;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
		private readonly TripBookingRepository $bookings,
		private readonly PhotoFiles $files,
	) {
	}

	#[\Override]
	public function check(string $userId, string $id, array $fields, ?SyncEntity $current): ?ApplyResult {
		if ($current === null) {
			$tripId = (string)($fields['tripId'] ?? '');
			$trip = $this->trips->findOwned($userId, $tripId);
			if ($trip === null || $trip->deleted) {
				return ApplyResult::rejected(ApplyResult::REASON_NOT_FOUND);
			}
			if ($this->bookings->countLiveByTrip($userId, $tripId) >= self::MAX_BOOKINGS_PER_TRIP) {
				return ApplyResult::invalid(['tripId' => 'cannot have more than ' . self::MAX_BOOKINGS_PER_TRIP . ' bookings']);
			}
		}

		if (array_key_exists('fileIds', $fields) && is_array($fields['fileIds'])) {
			$existing = $current instanceof TripBooking ? $current->fileIds : [];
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
