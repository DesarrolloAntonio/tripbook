<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Autofill;

/**
 * Wikipedia editions are named by the primary language subtag ("de"), while Nextcloud and
 * clients send locales ("de_DE", "en-GB", "sr@latin").
 */
final class LanguageCode {
	private const string LOCALE_PATTERN = '/^([a-z]{2,3})(?:[-_@][a-z0-9_@-]*)?\z/';

	/** The lowercase primary language of a locale; null when it does not look like one. */
	public static function primary(string $locale): ?string {
		return preg_match(self::LOCALE_PATTERN, strtolower($locale), $match) === 1 ? $match[1] : null;
	}
}
