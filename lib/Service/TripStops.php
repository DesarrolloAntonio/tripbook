<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Sync\RowStamper;
use OCA\Tripbook\Sync\TripFollowsPhotos;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\VersionClock;
use OCP\IDBConnection;

/**
 * Changes to the stops of a trip that touch several rows at once; each is one transaction and
 * one version for every row it writes, the trip included.
 */
final class TripStops {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly VersionClock $clock,
		private readonly RowStamper $stamper,
		private readonly TripRepository $trips,
		private readonly StopRepository $stops,
		private readonly TripPhotoRepository $photos,
		private readonly StopGrouper $grouper,
		private readonly TripFollowsPhotos $tripFollows,
	) {
	}

	/**
	 * Puts the photos that have no stop into stops (see StopGrouper).
	 *
	 * @throws NotFound the trip is not a live trip of the user
	 */
	public function group(string $userId, string $tripId): void {
		$this->inOneVersion($userId, $tripId, fn (int $version): bool => !$this->groupWithin($userId, $tripId, $version)->isEmpty());
	}

	/**
	 * The same inside the transaction of a caller that has allocated the version and stamps the
	 * trip itself.
	 */
	public function groupWithin(string $userId, string $tripId, int $version): StopPlan {
		$plan = $this->grouper->plan($this->photos->findLiveByTrip($userId, $tripId));
		foreach ($plan->joins as $stopId => $photos) {
			$this->move($photos, $stopId, $version);
		}
		foreach ($plan->newStops as $photos) {
			$this->move($photos, $this->insert($userId, $tripId, $version)->id, $version);
		}
		return $plan;
	}

	private function insert(string $userId, string $tripId, int $version): Stop {
		$stop = new Stop();
		$stop->id = Uuid::v7();
		$stop->userId = $userId;
		$stop->tripId = $tripId;
		$this->stamper->stamp($stop, $version, ['tripId', 'name']);
		$this->stops->insert($stop);
		return $stop;
	}

	/** @param list<TripPhoto> $photos */
	private function move(array $photos, ?string $stopId, int $version): void {
		foreach ($photos as $photo) {
			$photo->stopId = $stopId;
			$this->stamper->stamp($photo, $version, ['stopId']);
			$this->photos->update($photo);
		}
	}

	/**
	 * Runs a change of the trip's stops in a transaction and stamps the trip with its version.
	 *
	 * @param \Closure(int): bool $write gets the version; tells whether it wrote anything
	 * @throws NotFound the trip is not a live trip of the user
	 */
	private function inOneVersion(string $userId, string $tripId, \Closure $write): void {
		$this->connection->beginTransaction();
		try {
			// First, so that its row lock orders this write after any concurrent one of the user.
			$version = $this->clock->next($userId);
			$trip = $this->trips->findOwned($userId, $tripId);
			if ($trip === null || $trip->deleted) {
				throw new NotFound('Trip ' . $tripId . ' not found');
			}
			$written = $write($version);
			if ($written) {
				$this->tripFollows->stamp($trip, $version);
			}
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			throw $e;
		}
		if ($written) {
			$this->connection->commit();
		} else {
			// Nothing written: give the version back.
			$this->connection->rollBack();
		}
	}
}
