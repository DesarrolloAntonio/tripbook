<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

/** What importing files into a trip did. */
final readonly class ImportResult {
	public function __construct(
		/** New photos in the trip. */
		public int $added,
		/** Photos the user had hidden and that are shown again. */
		public int $restored,
		/** Files that are not images the user can read (or over the limit of one import). */
		public int $skipped,
	) {
	}
}
