<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Service;

use OCA\Viajes\Db\Place;
use OCA\Viajes\Db\PlaceRepository;
use OCA\Viajes\Db\Travel;
use OCA\Viajes\Db\TravelRepository;
use OCA\Viajes\Db\UserStateRepository;
use OCA\Viajes\Http\OsrmClient;
use OCA\Viajes\Sync\VersionClock;
use OCP\IDBConnection;

/**
 * Keeps the travel row of a place (drive time from the user's home) up to date.
 *
 * Travel rows are never deleted. "No travel" (no home, a place without coordinates, a deleted
 * place) is a row with status `none` and no values. Every change of a row takes the next
 * version of the user's clock in its own short transaction, so it shows up in pull; the
 * request to the routing service is made between those transactions, never inside one.
 *
 * Flow of one place: `pending` (visible to clients, written only when the place has no travel
 * row yet or it is `none`; an `ok`/`failed` row keeps showing its old state meanwhile) ->
 * request -> `ok` or `failed`. A result equal to the stored row writes nothing, so a
 * recalculation that finds the same route costs no version. A failure is retried by the daily
 * RetryUnfinishedTravel job.
 *
 * A run over many places is bounded: after FAILURE_LIMIT consecutive failures the routing
 * service is considered down and the remaining places are marked `failed` (left to the daily
 * retry) without further requests; after RUN_SECONDS of wall time the remaining places are
 * marked `pending` and a continuation job (the unfinished-only run) is queued.
 */
final class TravelService {
	/** Pause between two requests of one run: the public OSRM server allows about one per second. */
	public const int PAUSE_SECONDS = 1;
	/** Consecutive failed requests after which a run stops calling the routing service. */
	public const int FAILURE_LIMIT = 3;
	/** Wall time after which a run stops and queues a continuation. */
	public const int RUN_SECONDS = 300;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly VersionClock $clock,
		private readonly TravelRepository $travel,
		private readonly PlaceRepository $places,
		private readonly UserStateRepository $states,
		private readonly OsrmClient $osrm,
		private readonly Sleeper $sleeper,
		private readonly TravelQueue $queue,
	) {
	}

	/** Recomputes the travel of one place. */
	public function refresh(string $userId, string $placeId): void {
		$this->update($userId, $placeId, $this->places->findOwned($userId, $placeId), $this->home($userId), new TravelRun(PHP_INT_MAX));
	}

	/**
	 * Recomputes the travel of all the user's live places, or only of those whose travel failed
	 * or never finished, pausing between requests. Bounded: see the class comment.
	 */
	public function refreshAll(string $userId, bool $unfinishedOnly = false): void {
		$home = $this->home($userId);
		$run = new TravelRun($this->sleeper->now() + self::RUN_SECONDS);
		if ($unfinishedOnly) {
			foreach ($this->travel->findUnfinishedPlaceIds($userId) as $placeId) {
				$this->update($userId, $placeId, $this->places->findOwned($userId, $placeId), $home, $run);
			}
		} else {
			// Materialized: rows are written while iterating.
			foreach (iterator_to_array($this->places->findBy(['userId' => $userId]), false) as $place) {
				if (!$place->deleted) {
					$this->update($userId, $place->id, $place, $home, $run);
				}
			}
		}
		if ($run->stoppedBy === TravelRun::STOPPED_BY_TIME) {
			$this->queue->enqueueUnfinished($userId);
		}
	}

	/** @param array{lat: float, lon: float}|null $home */
	private function update(string $userId, string $placeId, ?Place $place, ?array $home, TravelRun $run): void {
		if ($place === null) {
			// Unknown id (or another user's): only a row that already exists is brought to `none`.
			if ($this->travel->findByPlaceIds($userId, [$placeId]) !== []) {
				$this->store($userId, $placeId, Travel::NONE, null, null, null);
			}
			return;
		}
		$target = $place->deleted || $place->latitude === null || $place->longitude === null
			? null
			: ['lat' => $place->latitude, 'lon' => $place->longitude];
		if ($home === null || $target === null) {
			$this->store($userId, $placeId, Travel::NONE, null, null, null);
			return;
		}
		$basis = [$home, $target];

		if ($run->stoppedBy === null && $this->sleeper->now() >= $run->deadline) {
			$run->stoppedBy = TravelRun::STOPPED_BY_TIME;
		}
		if ($run->stoppedBy !== null) {
			// Not computed in this run: whatever was stored is stale (the home or place changed).
			$status = $run->stoppedBy === TravelRun::STOPPED_BY_TIME ? Travel::PENDING : Travel::FAILED;
			$this->store($userId, $placeId, $status, null, null, $basis);
			return;
		}

		$existing = $this->travel->findByPlaceIds($userId, [$placeId])[$placeId] ?? null;
		if ($existing === null || $existing->status === Travel::NONE) {
			$this->store($userId, $placeId, Travel::PENDING, null, null, $basis);
		}
		if ($run->requested) {
			$this->sleeper->pause(self::PAUSE_SECONDS);
		}
		$run->requested = true;
		$route = $this->osrm->route($home['lat'], $home['lon'], $target['lat'], $target['lon']);
		if ($route === null) {
			$this->store($userId, $placeId, Travel::FAILED, null, null, $basis);
			if (++$run->consecutiveFailures >= self::FAILURE_LIMIT) {
				$run->stoppedBy = TravelRun::STOPPED_BY_FAILURES;
			}
			return;
		}
		$run->consecutiveFailures = 0;
		$this->store($userId, $placeId, Travel::OK, $route['durationS'], $route['distanceM'], $basis);
	}

	/** @return array{lat: float, lon: float}|null */
	private function home(string $userId): ?array {
		$state = $this->states->find($userId);
		return $state === null || $state->homeLat === null || $state->homeLon === null
			? null
			: ['lat' => $state->homeLat, 'lon' => $state->homeLon];
	}

	/**
	 * Writes the travel row with a new version; nothing (and no version) when it would not change.
	 *
	 * @param array{0: array{lat: float, lon: float}, 1: array{lat: float, lon: float}}|null $basis
	 *                                                                                              home and destination the values were computed for: when either changed meanwhile the
	 *                                                                                              write is dropped (the change queued a newer calculation)
	 */
	private function store(string $userId, string $placeId, string $status, ?int $durationS, ?int $distanceM, ?array $basis): void {
		$this->connection->beginTransaction();
		try {
			$version = $this->clock->next($userId);
			if ($basis !== null && !$this->basisIsCurrent($userId, $placeId, $basis)) {
				$this->connection->rollBack();
				return;
			}
			$row = $this->travel->findByPlaceIds($userId, [$placeId])[$placeId] ?? null;
			if ($row !== null && $row->status === $status && $row->durationS === $durationS && $row->distanceM === $distanceM) {
				$this->connection->rollBack();
				return;
			}
			$new = $row === null;
			$row ??= new Travel();
			$row->placeId = $placeId;
			$row->userId = $userId;
			[$row->status, $row->durationS, $row->distanceM, $row->version] = [$status, $durationS, $distanceM, $version];
			if ($new) {
				$this->travel->insert($row);
			} else {
				$this->travel->update($row);
			}
			$this->connection->commit();
		} catch (\Throwable $e) {
			if ($this->connection->inTransaction()) {
				$this->connection->rollBack();
			}
			throw $e;
		}
	}

	/** @param array{0: array{lat: float, lon: float}, 1: array{lat: float, lon: float}} $basis */
	private function basisIsCurrent(string $userId, string $placeId, array $basis): bool {
		$place = $this->places->findOwned($userId, $placeId);
		$target = $place === null || $place->deleted || $place->latitude === null || $place->longitude === null
			? null
			: ['lat' => $place->latitude, 'lon' => $place->longitude];
		return $this->home($userId) === $basis[0] && $target === $basis[1];
	}
}
