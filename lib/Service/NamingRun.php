<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Stop;

/**
 * What one round of naming stops did.
 */
final readonly class NamingRun {
	/**
	 * @param list<Stop> $named the stops that got a name, as they are now
	 * @param ?string $next the stop to go on after; null when no stop is left to look at
	 */
	public function __construct(
		public array $named,
		public ?string $next,
	) {
	}
}
