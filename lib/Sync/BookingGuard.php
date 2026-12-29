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
use OCA\Tripbook\Sync\Validator\BookingValidator;

/**
 * Enforces booking invariants that require DB or Nextcloud Files access:
 * - On create: trip must belong to the user and be live; max 200 live bookings per trip.
 * - On create/update: any newly added `fileIds` must exist in the user's own Files. Already
 *   linked `fileIds` that have since disappeared from Files remain accepted so edits to other
 *   fields are not blocked.
 *
 * File existence is prefetched outside EntityWriter's DB transaction so filesystem I/O never
 * holds database locks.
 */
final class BookingGuard implements ExternalPrefetchGuard {
	public const int MAX_BOOKINGS_PER_TRIP = 200;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
		private readonly TripBookingRepository $bookings,
		private readonly PhotoFiles $files,
	) {
	}

	#[\Override]
	public function prefetch(string $userId, string $id, array $rawFields): array {
		if (!array_key_exists('fileIds', $rawFields) || !is_array($rawFields['fileIds'])) {
			return [];
		}
		$current = $this->bookings->findOwned($userId, $id);
		$existing = ($current !== null && !$current->deleted) ? $current->fileIds : [];
		/** @var array<int, bool> $found */
		$found = [];
		/** @var mixed $fileId */
		foreach ($rawFields['fileIds'] as $fileId) {
			if (!is_int($fileId) || $fileId <= 0 || isset($found[$fileId]) || in_array($fileId, $existing, true)) {
				continue;
			}
			$found[$fileId] = $this->files->find($userId, $fileId) !== null;
			if (count($found) >= BookingValidator::MAX_ATTACHMENTS) {
				break;
			}
		}
		return ['files' => $found];
	}

	#[\Override]
	public function check(string $userId, string $id, array $fields, ?SyncEntity $current): ?ApplyResult {
		return $this->checkInternal($userId, $fields, $current, null);
	}

	#[\Override]
	public function checkWithContext(string $userId, string $id, array $fields, ?SyncEntity $current, array $context): ?ApplyResult {
		/** @var array<int, bool>|null $prefetched */
		$prefetched = is_array($context['files'] ?? null) ? $context['files'] : [];
		return $this->checkInternal($userId, $fields, $current, $prefetched);
	}

	/**
	 * @param array<string, mixed> $fields
	 * @param ?array<int, bool> $prefetchedFiles null only when check() is called directly outside EntityWriter
	 */
	private function checkInternal(string $userId, array $fields, ?SyncEntity $current, ?array $prefetchedFiles): ?ApplyResult {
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
				$exists = $prefetchedFiles !== null
					? ($prefetchedFiles[$fileId] ?? false)
					: ($this->files->find($userId, $fileId) !== null);
				if (!$exists) {
					return ApplyResult::invalid(['fileIds' => 'file ' . $fileId . ' not found in your Files']);
				}
			}
		}

		return null;
	}
}
