<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;

/**
 * Stop side effects, all in the writer's transaction and with the mutation's version:
 *
 * - any stop write stamps its trip, so the trip reappears in pull (as it follows its photos);
 * - deleting a stop frees its photos, which stay in the trip;
 * - deleting a trip tombstones its live stops;
 * - deleting a place unlinks the stops that were at it (or were said not to be).
 */
final class StopCascade implements DeleteCascade, WriteHook {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly StopRepository $stops,
		private readonly TripPhotoRepository $photos,
		private readonly TripRepository $trips,
		private readonly TripFollowsPhotos $tripFollows,
		private readonly RowStamper $stamper,
	) {
	}

	#[\Override]
	public function afterWrite(string $userId, SyncEntity $row, int $version, array $changed): void {
		if ($row instanceof Stop) {
			$this->stampTrip($userId, $row->tripId, $version);
		}
	}

	#[\Override]
	public function afterDelete(string $userId, SyncEntity $deleted, int $version): void {
		if ($deleted instanceof Stop) {
			$this->freePhotos($userId, $deleted, $version);
			$this->stampTrip($userId, $deleted->tripId, $version);
		} elseif ($deleted instanceof Trip) {
			$this->deleteStops($userId, $deleted, $version);
		} elseif ($deleted instanceof Place) {
			$this->unlinkStops($userId, $deleted, $version);
		}
	}

	private function unlinkStops(string $userId, Place $place, int $version): void {
		foreach ($this->stops->findLiveByPlace($userId, $place->id) as $stop) {
			$stop->placeId = $stop->match = null;
			$this->stamper->stamp($stop, $version, ['placeId', 'match']);
			$this->stops->update($stop);
			$this->stampTrip($userId, $stop->tripId, $version);
		}
	}

	private function freePhotos(string $userId, Stop $stop, int $version): void {
		foreach ($this->photos->findLiveByStop($userId, $stop->id) as $photo) {
			$photo->stopId = null;
			$this->stamper->stamp($photo, $version, ['stopId']);
			$this->photos->update($photo);
		}
	}

	private function deleteStops(string $userId, Trip $trip, int $version): void {
		foreach ($this->stops->findLiveByTrip($userId, $trip->id) as $stop) {
			$stop->deleted = true;
			$this->stamper->stamp($stop, $version);
			$this->stops->update($stop);
		}
	}

	private function stampTrip(string $userId, string $tripId, int $version): void {
		$trip = $this->trips->findOwned($userId, $tripId);
		if ($trip !== null && !$trip->deleted) {
			$this->tripFollows->stamp($trip, $version);
		}
	}
}
