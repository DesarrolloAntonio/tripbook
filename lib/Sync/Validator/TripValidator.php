<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync\Validator;

use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Uuid;

/**
 * Pure (no DB) validation of trip fields. The cover must also be a live photo of the trip
 * (TripGuard); the source is set by the server when photos are imported.
 */
final class TripValidator implements EntityValidator {
	public const int MAX_NAME_LENGTH = 255;
	public const int MAX_DAY_NOTES = 366;

	#[\Override]
	public function validate(array $fields, ?SyncEntity $current): array {
		if ($current !== null && !$current instanceof Trip) {
			throw new \InvalidArgumentException('TripValidator only validates trips');
		}

		$errors = [];
		$normalized = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($fields as $field => $value) {
			try {
				$normalized[$field] = match ($field) {
					'name' => $this->name($value),
					'startDate', 'endDate' => TripFields::calendarDate($value),
					'notes' => TripFields::markdownText($value),
					'dayNotes' => $this->dayNotes($value),
					'coverPhotoId' => $value === null || (is_string($value) && Uuid::isV7($value)) ? $value : throw new \DomainException('must be null or a lowercase UUID v7'),
					'budgetAmount' => $value === null ? null : ExpenseValidator::positiveAmount($value),
					'budgetCurrency' => $value === null || $value === '' ? null : ExpenseValidator::currencyCode($value),
					'source' => throw new \DomainException('is set by the server'),
					default => throw new \DomainException('unknown field'),
				};
			} catch (\DomainException $e) {
				$errors[$field] = $e->getMessage();
			}
		}
		if ($current === null && !array_key_exists('name', $fields)) {
			$errors['name'] = 'required';
		}
		if (!isset($errors['startDate']) && !isset($errors['endDate'])) {
			$this->checkOrder($normalized, $current, $errors);
		}
		if (!isset($errors['budgetAmount']) && !isset($errors['budgetCurrency'])) {
			$this->checkBudget($normalized, $current, $errors);
		}

		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return $normalized;
	}

	#[\Override]
	public function defaults(): array {
		return ['startDate' => null, 'endDate' => null, 'notes' => null, 'dayNotes' => null, 'coverPhotoId' => null, 'source' => null, 'budgetAmount' => null, 'budgetCurrency' => null];
	}

	#[\Override]
	public function coupledFields(): array {
		return [['startDate', 'endDate'], ['budgetAmount', 'budgetCurrency']];
	}

	private function name(mixed $value): string {
		return NameField::trimmed($value, self::MAX_NAME_LENGTH)
			?? throw new \DomainException('must be 1-' . self::MAX_NAME_LENGTH . ' characters');
	}

	/** @return array<string, string>|null */
	private function dayNotes(mixed $value): ?array {
		if ($value === null) {
			return null;
		}
		if (!is_array($value)) {
			throw new \DomainException('must be null or an object of YYYY-MM-DD dates to strings');
		}
		$notes = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($value as $day => $text) {
			$key = TripFields::calendarDate(is_string($day) ? $day : null);
			if ($key === null) {
				throw new \DomainException('keys must be YYYY-MM-DD dates');
			}
			$validated = TripFields::markdownText($text);
			if ($validated === null) {
				continue;
			}
			if (trim($validated) !== '') {
				$notes[$key] = $validated;
			}
		}
		if (count($notes) > self::MAX_DAY_NOTES) {
			throw new \DomainException('at most ' . self::MAX_DAY_NOTES . ' day notes');
		}
		return $notes === [] ? null : $notes;
	}

	/**
	 * The end is never before the start, comparing a submitted date with the stored other one.
	 *
	 * @param array<string, mixed> $normalized
	 * @param array<string, string> $errors
	 */
	private function checkOrder(array $normalized, ?Trip $current, array &$errors): void {
		$start = array_key_exists('startDate', $normalized) ? $normalized['startDate'] : $current?->startDate;
		$end = array_key_exists('endDate', $normalized) ? $normalized['endDate'] : $current?->endDate;
		if (!is_string($start) || !is_string($end) || $start <= $end) {
			return;
		}
		$field = array_key_exists('endDate', $normalized) ? 'endDate' : 'startDate';
		$errors[$field] = $field === 'endDate' ? 'must not be before startDate' : 'must not be after endDate';
	}

	/**
	 * A non-null budgetAmount requires a budgetCurrency.
	 *
	 * @param array<string, mixed> $normalized
	 * @param array<string, string> $errors
	 */
	private function checkBudget(array $normalized, ?Trip $current, array &$errors): void {
		/** @psalm-suppress MixedAssignment */
		$amount = array_key_exists('budgetAmount', $normalized) ? $normalized['budgetAmount'] : $current?->budgetAmount;
		/** @psalm-suppress MixedAssignment */
		$currency = array_key_exists('budgetCurrency', $normalized) ? $normalized['budgetCurrency'] : $current?->budgetCurrency;
		if ($amount !== null && $currency === null) {
			$errors['budgetCurrency'] = 'required when budgetAmount is set';
		}
	}
}
