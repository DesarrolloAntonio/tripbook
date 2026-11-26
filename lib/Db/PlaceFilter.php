<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

/**
 * Criteria of PlaceRepository::search(); null means "do not filter".
 */
final readonly class PlaceFilter {
	public function __construct(
		public ?string $category = null,
		public ?string $status = null,
		/** Only places with a live membership in this collection. */
		public ?string $collectionId = null,
		/** Exact match, case-insensitive. */
		public ?string $tag = null,
		/** Case-insensitive substring of name, location text or description. */
		public ?string $search = null,
		public int $limit = 200,
		public int $offset = 0,
	) {
	}
}
