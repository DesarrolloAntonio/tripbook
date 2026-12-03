<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;

/**
 * Trip photo side effects, all in the writer's transaction and with the mutation's version:
 *
 * - any trip photo write stamps its trip, without touching the trip's field versions, so the
 *   trip reappears in pull (as places follow their photos);
 * - hiding or deleting the trip's cover photo clears the cover;
 * - deleting a trip tombstones its live photos.
 *
 * Trip photos only reference files: no file is ever touched.
 */
final class TripPhotoCascade implements DeleteCascade, WriteHook {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripPhotoRepository $photos,
		private readonly TripRepository $trips,
		private readonly RowStamper $stamper,
	) {
	}

	#[\Override]
	public function afterWrite(string $userId, SyncEntity $row, int $version, array $changed): void {
		if ($row instanceof TripPhoto) {
			$this->stampTrip($userId, $row->tripId, $version, $row->hidden ? $row->id : null);
		}
	}

	#[\Override]
	public function afterDelete(string $userId, SyncEntity $deleted, int $version): void {
		if ($deleted instanceof TripPhoto) {
			$this->stampTrip($userId, $deleted->tripId, $version, $deleted->id);
			return;
		}
		if (!$deleted instanceof Trip) {
			return;
		}
		foreach ($this->photos->findLiveByTrip($userId, $deleted->id) as $photo) {
			$photo->deleted = true;
			$this->stamper->stamp($photo, $version);
			$this->photos->update($photo);
		}
	}

	/** Stamps a live trip with $version; clears its cover if it is $removedPhotoId. */
	private function stampTrip(string $userId, string $tripId, int $version, ?string $removedPhotoId): void {
		$trip = $this->trips->findOwned($userId, $tripId);
		if ($trip === null || $trip->deleted) {
			return;
		}
		$changed = [];
		if ($removedPhotoId !== null && $trip->coverPhotoId === $removedPhotoId) {
			$trip->coverPhotoId = null;
			$changed[] = 'coverPhotoId';
		}
		$this->stamper->stamp($trip, $version, $changed);
		$this->trips->update($trip);
	}
}
