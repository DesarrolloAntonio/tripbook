<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Search;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Service\CategoryLabels;
use OCA\Tripbook\Service\PlaceLinks;
use OCP\Search\SearchResultEntry;

/**
 * Turns places into entries of the unified search.
 */
final class PlaceSearchEntryFactory {
	private const string SUBLINE_SEPARATOR = ' · ';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly CategoryLabels $categories,
		private readonly PlaceLinks $links,
	) {
	}

	/**
	 * @param list<Place> $places of one user
	 * @return list<SearchResultEntry>
	 */
	public function entries(string $userId, array $places): array {
		$previews = $this->links->coverPreviews($userId, $places);
		$icon = $this->links->appIcon();

		return array_map(
			fn (Place $place): SearchResultEntry => new SearchResultEntry(
				$previews[$place->id] ?? '',
				$place->name,
				$this->subline($place),
				$this->links->place($place->id),
				$icon,
			),
			$places,
		);
	}

	private function subline(Place $place): string {
		return implode(self::SUBLINE_SEPARATOR, array_filter([$place->locationText, $this->categories->name($place->category)]));
	}
}
