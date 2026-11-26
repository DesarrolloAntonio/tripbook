<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

/**
 * Search text as cache keys see it.
 */
final class SearchText {
	/** Lower case and single spaces, so that the same search typed differently is the same key. */
	public static function normalize(string $text): string {
		return trim((string)preg_replace('/\s+/u', ' ', mb_strtolower($text)));
	}
}
