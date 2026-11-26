<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

final class Uuid {
	/** Lowercase canonical form, version nibble 7, RFC 4122 variant (8, 9, a, b). */
	private const string V7 = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

	public static function isV7(string $value): bool {
		return preg_match(self::V7, $value) === 1;
	}

	/** A new lowercase UUID v7: 48-bit Unix time in milliseconds, then random bits. */
	public static function v7(?int $unixMilliseconds = null): string {
		$milliseconds = $unixMilliseconds ?? (int)(microtime(true) * 1000);
		$bytes = substr(pack('J', $milliseconds), 2) . random_bytes(10);
		$bytes[6] = chr(0x70 | (ord($bytes[6]) & 0x0f));
		$bytes[8] = chr(0x80 | (ord($bytes[8]) & 0x3f));
		$hex = bin2hex($bytes);
		return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
	}
}
