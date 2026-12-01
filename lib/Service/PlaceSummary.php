<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Place;

/**
 * The one-line description of a place that Nextcloud shows outside the app.
 */
final class PlaceSummary {
	private const string SEPARATOR = ' · ';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly CategoryLabels $categories,
	) {
	}

	/** "Segovia · Hotel · 1 h 20 min": the location, the category and, when known, the drive time. */
	public function line(Place $place, ?string $driveTime = null): string {
		return implode(self::SEPARATOR, array_filter([$place->locationText, $this->categories->name($place->userId, $place->category), $driveTime]));
	}
}
