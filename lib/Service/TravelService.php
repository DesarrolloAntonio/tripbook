<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\Travel;
use OCA\Tripbook\Db\TravelRepository;
use OCA\Tripbook\Db\UserStateRepository;
use OCA\Tripbook\Exception\NoRoute;
use OCA\Tripbook\Http\OsrmClient;
use OCA\Tripbook\Sync\VersionClock;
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
 * request -> `ok`, `no_route` (the service found no road to the place) or `failed`. A result equal to the stored row writes nothing, so a
 * recalculation that finds the same route costs no version. A failure is retried by the daily
 * RetryUnfinishedTravel job.
 *
 * A run over many places is bounded, and stopping never touches a row that exists and is not
 * `none` (good values are not wiped by an outage). Places without a row (or `none`) get
 * `failed` (breaker) or `pending` (deadline) so that they are retried. Both stops queue a
 * continuation that carries on after the last processed place (ordered by id), so places not
 * reached still get a recalculation, e.g. after a home change:
 * - after FAILURE_LIMIT consecutive failures the routing service is considered down: no more
 *   requests, continuation in CONTINUE_AFTER_FAILURES_SECONDS (it trips again cheaply if the
 *   service is still down);
 * - after RUN_SECONDS of wall time: no more requests, continuation right away.
 */
final class TravelService {
	/** Pause between two requests of one run: the public OSRM server allows about one per second. */
	public const int PAUSE_SECONDS = 1;
	/** Consecutive failed requests after which a run stops calling the routing service. */
	public const int FAILURE_LIMIT = 3;
	/** Wall time after which a run stops and queues a continuation. */
	public const int RUN_SECONDS = 300;
	/** Delay of the continuation after the routing service looked down. */
	public const int CONTINUE_AFTER_FAILURES_SECONDS = 3600;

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
		private readonly PlaceReferenceCache $previews,
	) {
	}

	/** Recomputes the travel of one place. */
	public function refresh(string $userId, string $placeId): void {
		$this->update($userId, $placeId, $this->places->findOwned($userId, $placeId), $this->home($userId), new TravelRun(PHP_INT_MAX));
	}

	/**
	 * Recomputes the travel of all the user's live places, or only of those whose travel failed
	 * or never finished, pausing between requests. Bounded: see the class comment.
	 *
	 * @param string|null $afterPlaceId continue a stopped run: only places with a greater id
	 */
	public function refreshAll(string $userId, bool $unfinishedOnly = false, ?string $afterPlaceId = null): void {
		$home = $this->home($userId);
		$run = new TravelRun($this->sleeper->now() + self::RUN_SECONDS);
		if ($unfinishedOnly) {
			foreach ($this->travel->findUnfinishedPlaceIds($userId) as $placeId) {
				$this->update($userId, $placeId, $this->places->findOwned($userId, $placeId), $home, $run);
			}
			// Those rows are still unfinished.
			if ($run->stoppedBy === TravelRun::STOPPED_BY_TIME) {
				$this->queue->enqueueUnfinished($userId);
			}
			return;
		}

		// Materialized: rows are written while iterating. Deterministic order for the cursor.
		$places = array_values(array_filter(
			iterator_to_array($this->places->findBy(['userId' => $userId]), false),
			static fn (Place $place): bool => !$place->deleted && ($afterPlaceId === null || strcmp($place->id, $afterPlaceId) > 0),
		));
		usort($places, static fn (Place $a, Place $b): int => strcmp($a->id, $b->id));
		$lastProcessed = $afterPlaceId ?? '';
		foreach ($places as $place) {
			// Once the run stopped, a later place that needs no request (no home, no coordinates)
			// is still handled, but must not move the cursor past a place that was skipped.
			$wasStopped = $run->stoppedBy !== null;
			if ($this->update($userId, $place->id, $place, $home, $run) && !$wasStopped) {
				$lastProcessed = $place->id;
			}
		}
		if ($run->stoppedBy === TravelRun::STOPPED_BY_TIME) {
			$this->queue->enqueueUserAfter($userId, $lastProcessed);
		} elseif ($run->stoppedBy === TravelRun::STOPPED_BY_FAILURES) {
			$this->queue->enqueueUserAfter($userId, $lastProcessed, $this->sleeper->now() + self::CONTINUE_AFTER_FAILURES_SECONDS);
		}
	}

	/**
	 * @param array{lat: float, lon: float}|null $home
	 * @return bool false when the run had stopped and the place was left for the continuation
	 */
	private function update(string $userId, string $placeId, ?Place $place, ?array $home, TravelRun $run): bool {
		if ($place === null) {
			// Unknown id (or another user's): only a row that already exists is brought to `none`.
			if ($this->travel->findByPlaceIds($userId, [$placeId]) !== []) {
				$this->store($userId, $placeId, Travel::NONE, null, null, null);
			}
			return true;
		}
		$target = $place->deleted || $place->latitude === null || $place->longitude === null
			? null
			: ['lat' => $place->latitude, 'lon' => $place->longitude];
		if ($home === null || $target === null) {
			$this->store($userId, $placeId, Travel::NONE, null, null, null);
			return true;
		}
		$basis = [$home, $target];

		if ($run->stoppedBy === null && $this->sleeper->now() >= $run->deadline) {
			$run->stoppedBy = TravelRun::STOPPED_BY_TIME;
		}
		if ($run->stoppedBy !== null) {
			// Not computed in this run. Existing rows are left alone (the continuation recomputes
			// them; after an outage the old values are better than none); only a place without
			// a usable row yet says why.
			$existing = $this->travel->findByPlaceIds($userId, [$placeId])[$placeId] ?? null;
			if ($existing === null || $existing->status === Travel::NONE) {
				$this->store($userId, $placeId, $run->stoppedBy === TravelRun::STOPPED_BY_TIME ? Travel::PENDING : Travel::FAILED, null, null, $basis);
			}
			return false;
		}

		$existing = $this->travel->findByPlaceIds($userId, [$placeId])[$placeId] ?? null;
		if ($existing === null || $existing->status === Travel::NONE) {
			$this->store($userId, $placeId, Travel::PENDING, null, null, $basis);
		}
		if ($run->requested) {
			$this->sleeper->pause(self::PAUSE_SECONDS);
		}
		$run->requested = true;
		try {
			$route = $this->osrm->route($home['lat'], $home['lon'], $target['lat'], $target['lon']);
		} catch (NoRoute) {
			// An answer, not an outage: it neither counts as a failure nor is it retried.
			$run->consecutiveFailures = 0;
			$this->store($userId, $placeId, Travel::NO_ROUTE, null, null, $basis);
			return true;
		}
		if ($route === null) {
			$this->store($userId, $placeId, Travel::FAILED, null, null, $basis);
			if (++$run->consecutiveFailures >= self::FAILURE_LIMIT) {
				$run->stoppedBy = TravelRun::STOPPED_BY_FAILURES;
			}
			return true;
		}
		$run->consecutiveFailures = 0;
		$this->store($userId, $placeId, Travel::OK, $route['durationS'], $route['distanceM'], $basis);
		return true;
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
	 *                                                                                              home and destination the values were computed for, null when there was no drive to
	 *                                                                                              compute. When either changed meanwhile the write is dropped: the caller worked on
	 *                                                                                              an old copy, and the change queued a newer calculation.
	 */
	private function store(string $userId, string $placeId, string $status, ?int $durationS, ?int $distanceM, ?array $basis): void {
		$this->connection->beginTransaction();
		try {
			$version = $this->clock->next($userId);
			if ($this->basis($userId, $placeId) !== $basis) {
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
		// The previews of the place show its drive time.
		$this->previews->invalidate($placeId);
	}

	/**
	 * Home and destination of the drive to the place as they are now; null when there is no
	 * drive to compute (no home, or no place with coordinates).
	 *
	 * @return array{0: array{lat: float, lon: float}, 1: array{lat: float, lon: float}}|null
	 */
	private function basis(string $userId, string $placeId): ?array {
		$home = $this->home($userId);
		$place = $this->places->findOwned($userId, $placeId);
		if ($home === null || $place === null || $place->deleted || $place->latitude === null || $place->longitude === null) {
			return null;
		}
		return [$home, ['lat' => $place->latitude, 'lon' => $place->longitude]];
	}
}
