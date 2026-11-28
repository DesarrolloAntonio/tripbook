<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\PlaceFilter;
use OCA\Tripbook\Db\PlaceListRow;
use OCA\Tripbook\Db\PlaceRepository;

/**
 * Finds the user's places by a text typed in a search box (the unified search, the Smart Picker).
 */
final class PlaceSearch {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PlaceRepository $places,
	) {
	}

	/** Places whose name, location text or description contain $term, by name; none for a blank term. */
	public function find(string $userId, string $term, int $limit, int $offset): PlaceSearchPage {
		$term = trim($term);
		// A page of no places would never end a cursor walk.
		$limit = max(1, $limit);
		if ($term === '') {
			return new PlaceSearchPage([], false);
		}
		// One more than asked for tells whether another page exists.
		$rows = $this->places->search($userId, new PlaceFilter(search: $term, limit: $limit + 1, offset: $offset));
		$places = array_map(static fn (PlaceListRow $row): Place => $row->place, $rows);
		return new PlaceSearchPage(array_slice($places, 0, $limit), count($places) > $limit);
	}
}
