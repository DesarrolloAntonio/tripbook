<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\UserMigration;

/** The content of an imported photo, as a file inside the export (not yet in the user's Files). */
final readonly class ExportedPhoto {
	public function __construct(
		public string $path,
		public string $mime,
	) {
	}
}
