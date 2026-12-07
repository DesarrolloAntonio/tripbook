<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync\Validator;

/**
 * Shared validation rules for trip and stop fields (calendar dates and Markdown notes).
 */
final class TripFields {
	private const string DATE_FORMAT = 'Y-m-d';

	/** @throws \DomainException */
	public static function calendarDate(mixed $value): ?string {
		if ($value === null) {
			return null;
		}
		$date = is_string($value) ? \DateTimeImmutable::createFromFormat('!' . self::DATE_FORMAT, $value) : false;
		if ($date === false || $date->format(self::DATE_FORMAT) !== $value) {
			throw new \DomainException('must be null or a date YYYY-MM-DD');
		}
		return $date->format(self::DATE_FORMAT);
	}

	/** @throws \DomainException */
	public static function markdownText(mixed $value): ?string {
		if ($value === null) {
			return null;
		}
		if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
			throw new \DomainException('must be null or a UTF-8 string');
		}
		if (mb_strlen($value) > PlaceValidator::MAX_DESCRIPTION_LENGTH) {
			throw new \DomainException('must be at most ' . PlaceValidator::MAX_DESCRIPTION_LENGTH . ' characters');
		}
		return $value;
	}
}
