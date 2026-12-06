<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Sync\Serializer;

/**
 * A trip as its page needs it: the trip with its stops and its photos.
 *
 * @psalm-import-type TripbookTripDetails from ResponseDefinitions
 */
final class TripDetails {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
		private readonly StopRepository $stops,
		private readonly TripPhotos $photos,
	) {
	}

	/** @return TripbookTripDetails|null null when the trip is not a live trip of the user */
	public function of(string $userId, string $tripId): ?array {
		$trip = $this->trips->findOwned($userId, $tripId);
		if ($trip === null || $trip->deleted) {
			return null;
		}
		/** @var TripbookTripDetails $details Serializer rows have the documented shape */
		$details = [
			...Serializer::toArray($trip),
			'stops' => array_map(Serializer::toArray(...), $this->stops->findLiveByTrip($userId, $tripId)),
			'photos' => array_map(Serializer::toArray(...), $this->photos->ofTrip($userId, $tripId)),
		];
		return $details;
	}
}
