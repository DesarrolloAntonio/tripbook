<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync\Validator;

/**
 * The rule of a short name: UTF-8, trimmed, never empty.
 */
final class NameField {
	/** @return ?string the trimmed name; null when the value is not a name of 1 to $maxLength characters */
	public static function trimmed(mixed $value, int $maxLength): ?string {
		if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
			return null;
		}
		$name = trim($value);
		$length = mb_strlen($name);
		return $length >= 1 && $length <= $maxLength ? $name : null;
	}
}
