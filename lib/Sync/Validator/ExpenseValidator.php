<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync\Validator;

use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\TripExpense;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Uuid;

/**
 * Pure (no DB / no Files) validation of trip expense fields.
 *
 * `amount` and `currency` are coupled for sync conflict detection: a conflict on either widens
 * to both. Trip ownership, per-trip expense limit (1000), optional `bookingId` ownership, and
 * ownership of newly added `fileIds` are enforced by ExpenseGuard.
 */
final class ExpenseValidator implements EntityValidator {
	/** @var list<'lodging'|'transport'|'food'|'activity'|'shopping'|'other'> */
	public const array CATEGORIES = [
		'lodging',
		'transport',
		'food',
		'activity',
		'shopping',
		'other',
	];

	public const int MAX_TITLE_LENGTH = 200;
	public const int MAX_NOTES_LENGTH = 2000;
	public const float MAX_AMOUNT = 999_999_999.99;
	public const int MAX_ATTACHMENTS = 10;
	public const int MAX_POSITION = 1_000_000;

	#[\Override]
	public function validate(array $fields, ?SyncEntity $current): array {
		if ($current !== null && !$current instanceof TripExpense) {
			throw new \InvalidArgumentException('ExpenseValidator only validates expenses');
		}

		$errors = [];
		$normalized = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($fields as $field => $value) {
			try {
				$normalized[$field] = match ($field) {
					'tripId' => $this->tripId($value, $current),
					'category' => $this->category($value),
					'title' => $this->title($value),
					'amount' => self::positiveAmount($value),
					'currency' => self::currencyCode($value),
					'date' => TripFields::calendarDate($value),
					'notes' => $this->optionalText($value, self::MAX_NOTES_LENGTH),
					'bookingId' => $this->bookingId($value),
					'fileIds' => $this->fileIds($value),
					'position' => $this->position($value),
					'attachments' => throw new \DomainException('is read-only'),
					default => throw new \DomainException('unknown field'),
				};
			} catch (\DomainException $e) {
				$errors[$field] = $e->getMessage();
			}
		}

		if ($current === null) {
			foreach (['tripId', 'title', 'amount', 'currency'] as $required) {
				if (!array_key_exists($required, $fields)) {
					$errors[$required] = 'required';
				}
			}
		}

		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return $normalized;
	}

	#[\Override]
	public function defaults(): array {
		return [
			'category' => 'other',
			'date' => null,
			'notes' => null,
			'bookingId' => null,
			'fileIds' => [],
			'position' => 0,
		];
	}

	#[\Override]
	public function coupledFields(): array {
		return [['amount', 'currency']];
	}

	/** Validates a positive finite monetary amount rounded to 2 decimal places. */
	public static function positiveAmount(mixed $value): float {
		if (!is_int($value) && !is_float($value)) {
			throw new \DomainException('must be a positive number');
		}
		$float = (float)$value;
		if (!is_finite($float) || $float <= 0.0 || $float > self::MAX_AMOUNT) {
			throw new \DomainException('must be greater than 0 and at most ' . self::MAX_AMOUNT);
		}
		$rounded = round($float, 2);
		if ($rounded <= 0.0) {
			throw new \DomainException('must be greater than 0');
		}
		return $rounded;
	}

	/** Validates a 3-letter uppercase ISO 4217 currency code (e.g. EUR, USD). */
	public static function currencyCode(mixed $value): string {
		if (!is_string($value)) {
			throw new \DomainException('must be a 3-letter ISO currency code');
		}
		$code = strtoupper(trim($value));
		if (preg_match('/^[A-Z]{3}\z/', $code) !== 1) {
			throw new \DomainException('must be a 3-letter ISO currency code');
		}
		return $code;
	}

	private function tripId(mixed $value, ?TripExpense $current): string {
		if (!is_string($value) || !Uuid::isV7($value)) {
			throw new \DomainException('must be a lowercase UUID v7');
		}
		if ($current !== null && $value !== $current->tripId) {
			throw new \DomainException('cannot be changed');
		}
		return $value;
	}

	/** @return 'lodging'|'transport'|'food'|'activity'|'shopping'|'other' */
	private function category(mixed $value): string {
		if (!is_string($value)) {
			throw new \DomainException('must be one of: ' . implode(', ', self::CATEGORIES));
		}
		$trimmed = trim($value);
		if (!in_array($trimmed, self::CATEGORIES, true)) {
			throw new \DomainException('must be one of: ' . implode(', ', self::CATEGORIES));
		}
		return $trimmed;
	}

	private function title(mixed $value): string {
		return NameField::trimmed($value, self::MAX_TITLE_LENGTH)
			?? throw new \DomainException('must be between 1 and ' . self::MAX_TITLE_LENGTH . ' characters');
	}

	private function optionalText(mixed $value, int $maxLength): ?string {
		if ($value === null) {
			return null;
		}
		if (!is_string($value)) {
			throw new \DomainException('must be a string');
		}
		$trimmed = trim($value);
		if ($trimmed === '') {
			return null;
		}
		if (mb_strlen($trimmed) > $maxLength) {
			throw new \DomainException('must be at most ' . $maxLength . ' characters');
		}
		return $trimmed;
	}

	private function bookingId(mixed $value): ?string {
		if ($value === null || $value === '') {
			return null;
		}
		if (!is_string($value) || !Uuid::isV7($value)) {
			throw new \DomainException('must be null or a lowercase UUID v7');
		}
		return $value;
	}

	/** @return list<int> */
	private function fileIds(mixed $value): array {
		if ($value === null) {
			return [];
		}
		if (!is_array($value) || !array_is_list($value)) {
			throw new \DomainException('must be a list of file ids');
		}
		$unique = [];
		/** @var mixed $entry */
		foreach ($value as $entry) {
			if (!is_int($entry) || $entry <= 0) {
				throw new \DomainException('must contain positive integer file ids');
			}
			$unique[$entry] = $entry;
		}
		$ids = array_values($unique);
		if (count($ids) > self::MAX_ATTACHMENTS) {
			throw new \DomainException('cannot attach more than ' . self::MAX_ATTACHMENTS . ' files');
		}
		return $ids;
	}

	private function position(mixed $value): int {
		if (!is_int($value) || $value < 0 || $value > self::MAX_POSITION) {
			throw new \DomainException('must be an integer between 0 and ' . self::MAX_POSITION);
		}
		return $value;
	}
}
