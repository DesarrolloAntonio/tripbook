<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Place;

/**
 * One page of PlaceSearch.
 */
final readonly class PlaceSearchPage {
	/** @param list<Place> $places */
	public function __construct(
		public array $places,
		/** Whether places follow this page. */
		public bool $hasMore,
	) {
	}
}
