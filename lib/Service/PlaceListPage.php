<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\ResponseDefinitions;

/**
 * One page of the places list.
 *
 * @psalm-import-type TripbookPlaceListItem from ResponseDefinitions
 */
final readonly class PlaceListPage {
	/** @param list<TripbookPlaceListItem> $items */
	public function __construct(
		public array $items,
		/** Places hidden by the drive limit only because their drive time is unknown. */
		public int $hiddenWithoutDriveTime,
	) {
	}
}
