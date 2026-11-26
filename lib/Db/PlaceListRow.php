<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

/**
 * A place of PlaceRepository::search() with the requesting user's travel columns.
 */
final readonly class PlaceListRow {
	public function __construct(
		public Place $place,
		public ?int $durationS,
		public ?int $distanceM,
		/** Null when no travel row exists for the place. */
		public ?string $travelStatus,
	) {
	}
}
