<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\PlaceFilter;
use OCA\Tripbook\Db\PlaceListRow;
use OCA\Tripbook\Db\PlaceRepository;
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
	) {
	}

	public function list(string $userId, PlaceFilter $filter): PlaceListPage {
		$items = [];
		foreach ($this->places->search($userId, $filter) as $row) {
			/** @var TripbookPlaceListItem $item Serializer rows have the documented shape */
			$item = [...Serializer::toArray($row->place), 'travel' => self::travelSummary($row)];
			$items[] = $item;
		}
		$hidden = $filter->maxDriveSeconds === null ? 0 : $this->places->countWithoutDriveTime($userId, $filter);
		return new PlaceListPage($items, $hidden);
	}

	/** @return array{durationS: ?int, distanceM: ?int, status: string}|null */
	private static function travelSummary(PlaceListRow $row): ?array {
		return $row->travelStatus === null ? null : ['durationS' => $row->durationS, 'distanceM' => $row->distanceM, 'status' => $row->travelStatus];
	}
}
