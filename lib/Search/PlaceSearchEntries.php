<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Search;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Service\PlaceCovers;
use OCA\Tripbook\Service\PlaceLinks;
use OCA\Tripbook\Service\PlaceSummary;
use OCP\Search\SearchResultEntry;

/**
 * Turns places into entries of the unified search.
 */
final class PlaceSearchEntries {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PlaceCovers $covers,
		private readonly PlaceSummary $summary,
		private readonly PlaceLinks $links,
	) {
	}

	/**
	 * @param list<Place> $places of one user
	 * @return list<SearchResultEntry>
	 */
	public function build(string $userId, array $places): array {
		$previews = $this->covers->previews($userId, $places);
		$icon = $this->links->appIcon();

		return array_map(
			fn (Place $place): SearchResultEntry => new SearchResultEntry(
				$previews[$place->id] ?? '',
				$place->name,
				$this->summary->line($place),
				$this->links->place($place->id),
				$icon,
			),
			$places,
		);
	}
}
