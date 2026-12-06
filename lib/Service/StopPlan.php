<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\TripPhoto;

/**
 * What grouping the photos of a trip asks for: photos to put in stops that exist, and stops to make.
 */
final readonly class StopPlan {
	/**
	 * @param array<string, non-empty-list<TripPhoto>> $joins photos to add to a stop, by stop id
	 * @param list<non-empty-list<TripPhoto>> $newStops the photos of each stop to make, in the order they were taken
	 */
	public function __construct(
		public array $joins,
		public array $newStops,
	) {
	}

	public function isEmpty(): bool {
		return $this->joins === [] && $this->newStops === [];
	}
}
