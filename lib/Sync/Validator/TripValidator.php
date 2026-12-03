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

	private const string DATE_FORMAT = 'Y-m-d';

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
					'startDate', 'endDate' => $this->date($value),
					'notes' => $this->notes($value),
					'coverPhotoId' => $value === null || (is_string($value) && Uuid::isV7($value)) ? $value : throw new \DomainException('must be null or a lowercase UUID v7'),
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

		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return $normalized;
	}

	#[\Override]
	public function defaults(): array {
		return ['startDate' => null, 'endDate' => null, 'notes' => null, 'coverPhotoId' => null, 'source' => null];
	}

	#[\Override]
	public function coupledFields(): array {
		return [['startDate', 'endDate']];
	}

	private function name(mixed $value): string {
		$name = is_string($value) && mb_check_encoding($value, 'UTF-8') ? trim($value) : '';
		$length = mb_strlen($name);
		if ($length < 1 || $length > self::MAX_NAME_LENGTH) {
			throw new \DomainException('must be 1-' . self::MAX_NAME_LENGTH . ' characters');
		}
		return $name;
	}

	private function date(mixed $value): ?string {
		if ($value === null) {
			return null;
		}
		$date = is_string($value) ? \DateTimeImmutable::createFromFormat('!' . self::DATE_FORMAT, $value) : false;
		if ($date === false || $date->format(self::DATE_FORMAT) !== $value) {
			throw new \DomainException('must be null or a date YYYY-MM-DD');
		}
		return $date->format(self::DATE_FORMAT);
	}

	private function notes(mixed $value): ?string {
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
}
