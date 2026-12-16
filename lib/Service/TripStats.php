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
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Db\TripShareRepository;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Sync\Validator\PlaceValidator;

/**
 * Per-trip statistics for the user's travel summary view (days, route distance, stops, photos,
 * linked places, and year/month attribution) without triggering any external OSRM requests.
 *
 * @psalm-import-type TripbookTripStatItem from ResponseDefinitions
 * @psalm-import-type TripbookTripsStats from ResponseDefinitions
 */
final class TripStats {
	private const int MAX_PLANNED_DAYS = 366;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
		private readonly StopRepository $stops,
		private readonly TripPhotoRepository $photos,
		private readonly PlaceRepository $places,
		private readonly TripShareRepository $shares,
		private readonly TripRoute $tripRoute,
	) {
	}

	/** @return TripbookTripsStats */
	public function of(string $userId): array {
		$places = $this->places->findAllLive($userId);
		/** @var array<string, Place> $placesById */
		$placesById = [];
		$visitedPlacesTotal = 0;
		foreach ($places as $place) {
			$placesById[$place->id] = $place;
			if ($place->status === PlaceValidator::STATUS_VISITED) {
				$visitedPlacesTotal++;
			}
		}

		$liveTrips = array_reverse($this->trips->findAllLive($userId));
		if ($liveTrips === []) {
			return ['trips' => [], 'visitedPlacesTotal' => $visitedPlacesTotal];
		}

		$summaries = $this->photos->summaries($userId);
		$sharedTrips = $this->shares->sharedTripIds($userId);
		$storedRoutes = $this->tripRoute->storedFullDistances($userId);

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

		/** @var list<TripbookTripStatItem> $items */
		$items = [];
		foreach ($liveTrips as $trip) {
			$tripStops = $stopsByTrip[$trip->id] ?? [];
			$allPhotos = $photosByTrip[$trip->id] ?? [];
			$visiblePhotos = array_values(array_filter($allPhotos, static fn (TripPhoto $p): bool => !$p->hidden));
			$summary = $summaries[$trip->id] ?? ['photoCount' => 0, 'firstTakenAt' => null, 'lastTakenAt' => null, 'firstPhotoId' => null];

			$dates = self::collectDates($trip, $tripStops, $visiblePhotos);
			$sortedDates = array_keys($dates);
			sort($sortedDates);
			/** @var array<string, int> $daysByMonth */
			$daysByMonth = [];
			foreach ($sortedDates as $calendarDate) {
				$ym = substr($calendarDate, 0, 7);
				$daysByMonth[$ym] = ($daysByMonth[$ym] ?? 0) + 1;
			}
			$startDate = $trip->startDate
				?? ($summary['firstTakenAt'] !== null ? substr($summary['firstTakenAt'], 0, 10) : ($sortedDates[0] ?? null));
			$endDate = $trip->endDate
				?? ($summary['lastTakenAt'] !== null ? substr($summary['lastTakenAt'], 0, 10) : ($sortedDates === [] ? null : $sortedDates[count($sortedDates) - 1]));
			$anchor = $startDate ?? $endDate;
			$year = $anchor !== null ? (int)substr($anchor, 0, 4) : null;
			$month = $anchor !== null ? (int)substr($anchor, 5, 2) : null;

			$positions = StopPositions::of($allPhotos, null, $tripStops, $places);
			$distance = $this->tripRoute->storedOrStraightDistanceM($positions, $storedRoutes[$trip->id] ?? null);

			/** @var array<string, true> $linkedPlaces */
			$linkedPlaces = [];
			foreach ($tripStops as $stop) {
				if ($stop->match === Stop::MATCH_CONFIRMED && $stop->placeId !== null && isset($placesById[$stop->placeId])) {
					$linkedPlaces[$stop->placeId] = true;
				}
			}
			$linkedPlaceIds = array_keys($linkedPlaces);
			sort($linkedPlaceIds);

			$items[] = [
				'id' => $trip->id,
				'name' => $trip->name,
				'startDate' => $startDate,
				'endDate' => $endDate,
				'year' => $year,
				'month' => $month,
				'days' => count($dates),
				'dates' => $sortedDates,
				'daysByMonth' => $daysByMonth,
				'distanceM' => $distance !== null ? $distance['distanceM'] : null,
				'distanceEstimated' => $distance !== null && $distance['estimated'],
				'stops' => count($tripStops),
				'photos' => count($visiblePhotos),
				'planned' => count($visiblePhotos) === 0,
				'shared' => isset($sharedTrips[$trip->id]),
				'coverPhotoId' => $trip->coverPhotoId,
				'firstPhotoId' => $summary['firstPhotoId'],
				'linkedPlaceIds' => $linkedPlaceIds,
			];
		}

		return [
			'trips' => $items,
			'visitedPlacesTotal' => $visitedPlacesTotal,
		];
	}

	/**
	 * @param list<Stop> $stops
	 * @param list<TripPhoto> $visiblePhotos
	 * @return array<string, true>
	 */
	private static function collectDates(Trip $trip, array $stops, array $visiblePhotos): array {
		$dates = self::plannedDates($trip->startDate, $trip->endDate);
		foreach ($visiblePhotos as $photo) {
			if ($photo->takenAt !== null) {
				$dates[substr($photo->takenAt, 0, 10)] = true;
			}
		}
		foreach ($stops as $stop) {
			if ($stop->date !== null) {
				$dates[$stop->date] = true;
			}
		}
		return $dates;
	}

	/** @return array<string, true> */
	private static function plannedDates(?string $startDate, ?string $endDate): array {
		if ($startDate === null && $endDate === null) {
			return [];
		}
		if ($startDate === null) {
			return [$endDate => true];
		}
		if ($endDate === null || $endDate < $startDate) {
			return [$startDate => true];
		}
		$dates = [];
		$cursor = new \DateTimeImmutable($startDate . 'T00:00:00Z');
		$end = new \DateTimeImmutable($endDate . 'T00:00:00Z');
		for ($i = 0; $i < self::MAX_PLANNED_DAYS && $cursor <= $end; $i++) {
			$dates[$cursor->format('Y-m-d')] = true;
			$cursor = $cursor->modify('+1 day');
		}
		return $dates;
	}
}
