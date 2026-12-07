<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCP\IDBConnection;

/**
 * The visits to the user's places during their trips: a stop that the user confirmed was at a
 * place.
 *
 * @psalm-import-type TripbookPlaceVisit from ResponseDefinitions
 */
final class StopVisits {
	private const int DATE_LENGTH = 10;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly AfterCommit $afterCommit,
		private readonly EntityWriter $writer,
		private readonly StopRepository $stops,
		private readonly PlaceRepository $places,
		private readonly TripRepository $trips,
		private readonly TripPhotoRepository $photos,
	) {
	}

	/**
	 * Creates a stop of a trip by hand; when a place is given, links them as confirmed and marks
	 * the place as visited in the same transaction.
	 *
	 * @return array{stop: Stop, place: ?Place}
	 * @throws NotFound the trip or the place is not a live row of the user
	 * @throws ValidationFailed invalid stop fields
	 */
	public function create(
		string $userId,
		string $tripId,
		?string $name,
		?string $placeId,
		?string $date,
		?string $note,
		?float $latitude = null,
		?float $longitude = null,
		?int $position = null,
	): array {
		$stopId = Uuid::v7();
		$fields = [
			'tripId' => $tripId,
			'name' => $name,
			'date' => $date,
			'note' => $note,
			'latitude' => $latitude,
			'longitude' => $longitude,
			'position' => $position,
		];
		if ($placeId !== null) {
			$fields['placeId'] = $placeId;
			$fields['match'] = Stop::MATCH_CONFIRMED;
		}
		$mark = $this->afterCommit->mark();
		$this->connection->beginTransaction();
		try {
			$this->live($this->trips->findOwned($userId, $tripId));
			$place = $placeId === null ? null : $this->live($this->places->findOwned($userId, $placeId));
			$result = $this->writer->apply($userId, new Mutation(EntityType::Stop->value, $stopId, Mutation::UPSERT, null, $fields));
			if ($result->status !== ApplyResult::APPLIED) {
				if ($result->reason === ApplyResult::REASON_VALIDATION) {
					/** @var array<string, string> $errors */
					$errors = $result->server !== null && is_array($result->server['errors'] ?? null) ? $result->server['errors'] : [];
					throw new ValidationFailed($errors);
				}
				throw new NotFound('Stop could not be created');
			}
			if ($place !== null) {
				$this->write($userId, EntityType::Place, $place, ['status' => PlaceValidator::STATUS_VISITED]);
			}
			$this->connection->commit();
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			$this->afterCommit->discardSince($mark);
			throw $e;
		}
		$this->afterCommit->run();
		return [
			'stop' => $this->live($this->stops->findOwned($userId, $stopId)),
			'place' => $placeId === null ? null : $this->live($this->places->findOwned($userId, $placeId)),
		];
	}

	/**
	 * Creates multiple ordered stops in a trip from parsed GPX waypoints in one transaction.
	 *
	 * @param list<array{name: ?string, latitude: float, longitude: float, date: ?string, note: ?string}> $waypoints
	 * @return int number of stops created
	 * @throws NotFound the trip is not a live row of the user
	 * @throws ValidationFailed invalid stop fields
	 */
	public function importWaypoints(string $userId, string $tripId, array $waypoints): int {
		$mark = $this->afterCommit->mark();
		$this->connection->beginTransaction();
		try {
			$this->live($this->trips->findOwned($userId, $tripId));
			/** @var array<string, int> $nextPosition next position index per date bucket */
			$nextPosition = [];
			foreach ($this->stops->findLiveByTrip($userId, $tripId) as $existing) {
				$bucket = $existing->date ?? '';
				$candidate = $existing->position !== null ? $existing->position + 1 : 1;
				$nextPosition[$bucket] = max($nextPosition[$bucket] ?? 0, $candidate);
			}
			foreach ($waypoints as $waypoint) {
				$bucket = $waypoint['date'] ?? '';
				$position = $nextPosition[$bucket] ?? 0;
				$nextPosition[$bucket] = $position + 1;
				$result = $this->writer->apply($userId, new Mutation(
					EntityType::Stop->value,
					Uuid::v7(),
					Mutation::UPSERT,
					null,
					[
						'tripId' => $tripId,
						'name' => $waypoint['name'],
						'date' => $waypoint['date'],
						'note' => $waypoint['note'],
						'latitude' => $waypoint['latitude'],
						'longitude' => $waypoint['longitude'],
						'position' => $position,
					],
				));
				if ($result->status !== ApplyResult::APPLIED) {
					if ($result->reason === ApplyResult::REASON_VALIDATION) {
						/** @var array<string, string> $errors */
						$errors = $result->server !== null && is_array($result->server['errors'] ?? null) ? $result->server['errors'] : [];
						throw new ValidationFailed($errors);
					}
					throw new NotFound('Stop could not be created');
				}
			}
			$this->connection->commit();
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			$this->afterCommit->discardSince($mark);
			throw $e;
		}
		$this->afterCommit->run();
		return count($waypoints);
	}

	/**
	 * The stop was at the place: links them and marks the place as visited, both or neither.
	 *
	 * @return array{stop: Stop, place: Place} as they are afterwards
	 * @throws NotFound one of them is not a live row of the user
	 */
	public function confirm(string $userId, string $stopId, string $placeId): array {
		$mark = $this->afterCommit->mark();
		$this->connection->beginTransaction();
		try {
			$this->write($userId, EntityType::Stop, $this->live($this->stops->findOwned($userId, $stopId)), ['placeId' => $placeId, 'match' => Stop::MATCH_CONFIRMED]);
			$this->write($userId, EntityType::Place, $this->live($this->places->findOwned($userId, $placeId)), ['status' => PlaceValidator::STATUS_VISITED]);
			$this->connection->commit();
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			$this->afterCommit->discardSince($mark);
			throw $e;
		}
		$this->afterCommit->run();
		return ['stop' => $this->live($this->stops->findOwned($userId, $stopId)), 'place' => $this->live($this->places->findOwned($userId, $placeId))];
	}

	/**
	 * @return list<TripbookPlaceVisit> the stops that were at the place, the latest first and the undated ones last
	 * @throws NotFound the place is not a live place of the user
	 */
	public function of(string $userId, string $placeId): array {
		$this->live($this->places->findOwned($userId, $placeId));
		$visits = [];
		foreach ($this->stops->findLiveByPlace($userId, $placeId) as $stop) {
			$trip = $this->trips->findOwned($userId, $stop->tripId);
			if ($stop->match === Stop::MATCH_CONFIRMED && $trip !== null && !$trip->deleted) {
				$visits[] = ['tripId' => $trip->id, 'tripName' => $trip->name, 'stopId' => $stop->id, 'date' => $this->dateOf($userId, $stop)];
			}
		}
		usort($visits, static fn (array $a, array $b): int => [$b['date'], $a['stopId']] <=> [$a['date'], $b['stopId']]);
		return $visits;
	}

	/** The local date of the first visible photo of the stop that has one, else the stop's own date. */
	private function dateOf(string $userId, Stop $stop): ?string {
		$taken = [];
		foreach ($this->photos->findLiveByStop($userId, $stop->id) as $photo) {
			if (!$photo->hidden && $photo->takenAt !== null) {
				$taken[] = $photo->takenAt;
			}
		}
		return $taken === [] ? $stop->date : substr(min($taken), 0, self::DATE_LENGTH);
	}

	/**
	 * @param array<string, mixed> $fields
	 * @throws NotFound the writer did not take the change: a row it needs is gone
	 */
	private function write(string $userId, EntityType $type, Stop|Place $row, array $fields): void {
		$result = $this->writer->apply($userId, new Mutation($type->value, $row->id, Mutation::UPSERT, $row->version, $fields));
		if ($result->status !== ApplyResult::APPLIED) {
			throw new NotFound($type->value . ' ' . $row->id . ' could not be changed');
		}
	}

	/**
	 * @template T of Stop|Place|Trip
	 * @param T|null $row
	 * @return T
	 * @throws NotFound
	 */
	private function live(Stop|Place|Trip|null $row): Stop|Place|Trip {
		if ($row === null || $row->deleted) {
			throw new NotFound('Not a live row of the user');
		}
		return $row;
	}
}
