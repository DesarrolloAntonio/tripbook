<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\PlaceFilter;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\Travel;
use OCA\Tripbook\Db\TravelRepository;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Sync\Serializer;

/**
 * The places list of the web UI: places with the user's drive time to each.
 *
 * @psalm-import-type TripbookPlaceListItem from ResponseDefinitions
 */
final class PlaceListing {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PlaceRepository $places,
		private readonly TravelRepository $travel,
	) {
	}

	public function list(string $userId, PlaceFilter $filter): PlaceListPage {
		$places = $this->places->search($userId, $filter);
		$travelByPlace = $this->travel->findByPlaceIds($userId, array_map(static fn (Place $place): string => $place->id, $places));

		$items = [];
		foreach ($places as $place) {
			/** @var TripbookPlaceListItem $item Serializer rows have the documented shape */
			$item = [...Serializer::toArray($place), 'travel' => self::travelSummary($travelByPlace[$place->id] ?? null)];
			$items[] = $item;
		}
		$hidden = $filter->maxDriveSeconds === null ? 0 : $this->places->countWithoutDriveTime($userId, $filter);
		return new PlaceListPage($items, $hidden);
	}

	/** @return array{durationS: ?int, distanceM: ?int, status: string}|null */
	private static function travelSummary(?Travel $travel): ?array {
		return $travel === null ? null : ['durationS' => $travel->durationS, 'distanceM' => $travel->distanceM, 'status' => $travel->status];
	}
}
