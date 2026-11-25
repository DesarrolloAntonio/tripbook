<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Sync;

final class Uuid {
	/** Lowercase canonical form, version nibble 7, RFC 4122 variant (8, 9, a, b). */
	private const string V7 = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

	public static function isV7(string $value): bool {
		return preg_match(self::V7, $value) === 1;
	}
}
