<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Sync\Serializer;

/**
 * The places of the user that the stops of a trip were at, and the ones they probably were at.
 * A suggestion is worked out on every read and never stored: only what the user decided about
 * a stop is.
 *
 * @psalm-import-type TripbookTripPlaces from ResponseDefinitions
 * @psalm-import-type TripbookSyncPlace from ResponseDefinitions
 */
final class TripPlaces {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
		private readonly StopRepository $stops,
		private readonly TripPhotoRepository $photos,
		private readonly PlaceRepository $places,
		private readonly SettingsService $settings,
	) {
	}

	/** @return TripbookTripPlaces|null null when the trip is not a live trip of the user */
	public function of(string $userId, string $tripId): ?array {
		$trip = $this->trips->findOwned($userId, $tripId);
		if ($trip === null || $trip->deleted) {
			return null;
		}
		$stops = $this->stops->findLiveByTrip($userId, $tripId);
		$places = $this->places->findAllLive($userId);
		$suggested = StopPlaceMatcher::suggest($this->undecided($userId, $tripId, $stops), $places, $this->settings->get($userId)['matchRadiusM']);
		$shown = array_flip([...$suggested, ...self::confirmed($stops)]);
		/** @var list<TripbookSyncPlace> $rows Serializer rows have the documented shape */
		$rows = array_map(Serializer::toArray(...), array_values(array_filter($places, static fn (Place $place): bool => isset($shown[$place->id]))));
		return ['places' => $rows, 'suggestions' => self::pairs($suggested)];
	}

	/**
	 * @param list<Stop> $stops
	 * @return list<StopPosition> where the stops that the user decided nothing about are
	 */
	private function undecided(string $userId, string $tripId, array $stops): array {
		$decided = [];
		foreach ($stops as $stop) {
			$decided[$stop->id] = $stop->match !== null;
		}
		return array_values(array_filter(
			StopPositions::of($this->photos->findLiveByTrip($userId, $tripId)),
			static fn (StopPosition $position): bool => ($decided[$position->stopId] ?? true) === false,
		));
	}

	/**
	 * @param list<Stop> $stops
	 * @return list<string> the ids of the places that the stops were at
	 */
	private static function confirmed(array $stops): array {
		$placeIds = [];
		foreach ($stops as $stop) {
			if ($stop->match === Stop::MATCH_CONFIRMED && $stop->placeId !== null) {
				$placeIds[] = $stop->placeId;
			}
		}
		return $placeIds;
	}

	/**
	 * @param array<string, string> $suggested
	 * @return list<array{stopId: string, placeId: string}>
	 */
	private static function pairs(array $suggested): array {
		$pairs = [];
		foreach ($suggested as $stopId => $placeId) {
			$pairs[] = ['stopId' => $stopId, 'placeId' => $placeId];
		}
		return $pairs;
	}
}
