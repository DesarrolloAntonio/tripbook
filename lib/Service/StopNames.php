<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;

/**
 * Names the stops that have no name after what is where their photos were taken. A name that
 * the user gave, or gives meanwhile, is never replaced.
 */
final class StopNames {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly StopRepository $stops,
		private readonly TripPhotoRepository $photos,
		private readonly GeocodeService $geocode,
		private readonly EntityWriter $writer,
	) {
	}

	/**
	 * Looks at the next unnamed stops of the trip, in the order of their ids.
	 *
	 * @param ?string $afterStopId the stop a round before this one ended at; null to start
	 * @param int $limit how many stops to ask the geocoding service about, at most
	 * @param ?string $language the language to name them in
	 * @throws UpstreamFailed the geocoding service failed; the stops named before it keep their names
	 */
	public function nameNext(string $userId, string $tripId, ?string $afterStopId, int $limit, ?string $language): NamingRun {
		$positions = [];
		foreach (StopPositions::of($this->photos->findLiveByTrip($userId, $tripId)) as $position) {
			$positions[$position->stopId] = $position;
		}
		$waiting = array_values(array_filter(
			$this->stops->findLiveByTrip($userId, $tripId),
			static fn (Stop $stop): bool => $stop->name === null && isset($positions[$stop->id]) && ($afterStopId === null || $stop->id > $afterStopId),
		));
		$named = [];
		foreach (array_slice($waiting, 0, $limit) as $stop) {
			$name = $this->geocode->nameAt($positions[$stop->id]->latitude, $positions[$stop->id]->longitude, $language);
			if ($name !== '' && $this->give($userId, $stop, $name)) {
				$named[] = $stop;
			}
		}
		return new NamingRun($named, count($waiting) > $limit ? $waiting[$limit - 1]->id : null);
	}

	/** @return bool false when the stop was renamed or deleted meanwhile */
	private function give(string $userId, Stop $stop, string $name): bool {
		$result = $this->writer->apply($userId, new Mutation(EntityType::Stop->value, $stop->id, Mutation::UPSERT, $stop->version, ['name' => $name]), true);
		if ($result->status !== ApplyResult::APPLIED || $result->version === null) {
			return false;
		}
		$stop->name = $name;
		$stop->version = $result->version;
		return true;
	}
}
