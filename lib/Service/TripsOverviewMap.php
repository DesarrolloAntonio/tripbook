<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\ResponseDefinitions;

/**
 * Ordered stop coordinates of every live trip of the user, for the all-trips map overview.
 *
 * @psalm-import-type TripbookTripsMapEntry from ResponseDefinitions
 */
final class TripsOverviewMap {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
		private readonly StopRepository $stops,
		private readonly TripPhotoRepository $photos,
		private readonly PlaceRepository $places,
	) {
	}

	/** @return list<TripbookTripsMapEntry> */
	public function of(string $userId): array {
		$liveTrips = array_reverse($this->trips->findAllLive($userId));
		if ($liveTrips === []) {
			return [];
		}

		/** @var array<string, list<Stop>> $stopsByTrip */
		$stopsByTrip = [];
		foreach ($this->stops->findAllLive($userId) as $stop) {
			$stopsByTrip[$stop->tripId][] = $stop;
		}
		/** @var array<string, list<TripPhoto>> $photosByTrip */
		$photosByTrip = [];
		foreach ($this->photos->findAllLive($userId) as $photo) {
			$photosByTrip[$photo->tripId][] = $photo;
		}
		$places = $stopsByTrip === [] ? [] : $this->places->findAllLive($userId);
		/** @var array<string, Place> $placesById */
		$placesById = [];
		foreach ($places as $place) {
			$placesById[$place->id] = $place;
		}

		$entries = [];
		foreach ($liveTrips as $trip) {
			$tripStops = $stopsByTrip[$trip->id] ?? [];
			$tripPhotos = $photosByTrip[$trip->id] ?? [];
			$positions = StopPositions::of($tripPhotos, null, $tripStops, $places);
			if ($positions === []) {
				continue;
			}
			/** @var array<string, Stop> $stopsById */
			$stopsById = [];
			foreach ($tripStops as $stop) {
				$stopsById[$stop->id] = $stop;
			}
			$points = [];
			foreach ($positions as $position) {
				$stop = $stopsById[$position->stopId] ?? null;
				$placeName = ($stop !== null && $stop->match === Stop::MATCH_CONFIRMED && $stop->placeId !== null)
					? ($placesById[$stop->placeId]->name ?? null)
					: null;
				$points[] = [
					'lat' => $position->latitude,
					'lon' => $position->longitude,
					'name' => $stop?->name ?? $placeName,
				];
			}
			$entries[] = [
				'tripId' => $trip->id,
				'points' => $points,
			];
		}
		return $entries;
	}
}
