<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync\Validator;

/**
 * The rule of every URL field (place link and sourceUrl, photo sourceUrl).
 */
final class UrlField {
	public const int MAX_LENGTH = 2048;

	/**
	 * An absolute http(s) URL with a host, stored as sent. Unlike FILTER_VALIDATE_URL (ASCII
	 * only), UTF-8 is accepted in the path, query and fragment and in the host (IDN), since
	 * that is what users copy from a browser's address bar.
	 *
	 * @throws \DomainException when the value is neither null nor such a URL
	 */
	public static function validate(mixed $value): ?string {
		if ($value === null) {
			return null;
		}
		$error = 'must be null or an http(s) URL of at most ' . self::MAX_LENGTH . ' bytes';
		if (!is_string($value) || strlen($value) > self::MAX_LENGTH || !mb_check_encoding($value, 'UTF-8')
			// No whitespace or control characters anywhere (ASCII or Unicode), and no backslash:
			// browsers read it as "/", parse_url() does not, so the two would see different hosts.
			|| preg_match('/[\s\p{Z}\p{Cc}\\\\]/u', $value) === 1) {
			throw new \DomainException($error);
		}
		$parts = parse_url($value);
		$scheme = $parts === false ? '' : strtolower($parts['scheme'] ?? '');
		$host = $parts === false ? '' : ($parts['host'] ?? '');
		if (!in_array($scheme, ['http', 'https'], true)
			|| !str_starts_with(strtolower($value), $scheme . '://')
			|| preg_match('/^(?:\[[0-9A-Fa-f:.]+\]|[^\/?#@\[\]<>"]+)$/u', $host) !== 1) {
			throw new \DomainException($error);
		}
		return $value;
	}

	/** The value when it is such a URL, else null. */
	public static function validOrNull(mixed $value): ?string {
		try {
			return self::validate($value);
		} catch (\DomainException) {
			return null;
		}
	}
}
