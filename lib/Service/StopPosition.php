<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

/**
 * Where a stop is: the middle of its visible photos that have a position.
 */
final readonly class StopPosition {
	public function __construct(
		public string $stopId,
		public float $latitude,
		public float $longitude,
	) {
	}
}
