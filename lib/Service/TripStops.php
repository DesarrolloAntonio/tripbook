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
use OCA\Tripbook\Exception\ValidationFailed;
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
		private readonly StopNameQueue $nameQueue,
	) {
	}

	/**
	 * Puts the photos that have no stop into stops (see StopGrouper); new stops are named in the
	 * background.
	 *
	 * @throws NotFound the trip is not a live trip of the user
	 */
	public function group(string $userId, string $tripId): void {
		$plan = null;
		$this->inOneVersion($userId, $tripId, function (int $version) use ($userId, $tripId, &$plan): bool {
			$plan = $this->groupWithin($userId, $tripId, $version);
			return !$plan->isEmpty();
		});
		if ($plan?->newStops !== [] && $plan !== null) {
			$this->nameQueue->enqueue($userId, $tripId);
		}
	}

	/**
	 * The same inside the transaction of a caller that has allocated the version, stamps the trip
	 * itself and, once committed, has the new stops named.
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

	/**
	 * Moves the photos of a stop into another stop of the same trip and deletes it.
	 *
	 * @return string the id of the trip
	 * @throws NotFound one of them is not a live stop of the user
	 * @throws ValidationFailed they are the same stop, or stops of different trips
	 */
	public function merge(string $userId, string $stopId, string $intoId): string {
		$tripId = $this->liveStop($userId, $stopId)->tripId;
		$this->inOneVersion($userId, $tripId, function (int $version) use ($userId, $stopId, $intoId): bool {
			$stop = $this->liveStop($userId, $stopId);
			$into = $this->liveStop($userId, $intoId);
			if ($into->id === $stop->id || $into->tripId !== $stop->tripId) {
				throw new ValidationFailed(['intoId' => 'must be another stop of the same trip']);
			}
			$this->move($this->photos->findLiveByStop($userId, $stop->id), $into->id, $version);
			$stop->deleted = true;
			$this->stamper->stamp($stop, $version);
			$this->stops->update($stop);
			return true;
		});
		return $tripId;
	}

	/**
	 * Starts a new stop with a photo of the stop and those taken after it; it is named in the
	 * background.
	 *
	 * @return string the id of the trip
	 * @throws NotFound the stop is not a live stop of the user
	 * @throws ValidationFailed the photo is not one of the stop, or it is its first one
	 */
	public function split(string $userId, string $stopId, string $fromPhotoId): string {
		$tripId = $this->liveStop($userId, $stopId)->tripId;
		$this->inOneVersion($userId, $tripId, function (int $version) use ($userId, $tripId, $stopId, $fromPhotoId): bool {
			$photos = TripPhotos::inTheOrderTaken($this->photos->findLiveByStop($userId, $this->liveStop($userId, $stopId)->id));
			$at = array_search($fromPhotoId, array_map(static fn (TripPhoto $photo): string => $photo->id, $photos), true);
			if ($at === false || $at === 0) {
				throw new ValidationFailed(['fromPhotoId' => 'must be a photo of the stop other than its first one']);
			}
			$this->move(array_slice($photos, $at), $this->insert($userId, $tripId, $version)->id, $version);
			return true;
		});
		$this->nameQueue->enqueue($userId, $tripId);
		return $tripId;
	}

	/** @throws NotFound */
	private function liveStop(string $userId, string $stopId): Stop {
		$stop = $this->stops->findOwned($userId, $stopId);
		if ($stop === null || $stop->deleted) {
			throw new NotFound('Stop ' . $stopId . ' not found');
		}
		return $stop;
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
	private function move(array $photos, string $stopId, int $version): void {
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
