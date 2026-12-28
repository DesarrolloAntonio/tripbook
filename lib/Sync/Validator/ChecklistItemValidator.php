<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync\Validator;

use OCA\Tripbook\Db\ChecklistItem;
use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Uuid;

/**
 * Pure (no DB) validation of checklist item fields.
 *
 * Limits: label 1..200 chars, category 0..64 chars, quantity 1..999, position >= 0.
 * `tripId` is required on create and cannot change afterwards (trip existence and the 500-item
 * per-trip limit are enforced by ChecklistItemGuard).
 */
final class ChecklistItemValidator implements EntityValidator {
	public const int MAX_LABEL_LENGTH = 200;
	public const int MAX_CATEGORY_LENGTH = 64;
	public const int MIN_QUANTITY = 1;
	public const int MAX_QUANTITY = 999;
	public const int MAX_POSITION = 1_000_000;

	#[\Override]
	public function validate(array $fields, ?SyncEntity $current): array {
		if ($current !== null && !$current instanceof ChecklistItem) {
			throw new \InvalidArgumentException('ChecklistItemValidator only validates checklist items');
		}

		$errors = [];
		$normalized = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($fields as $field => $value) {
			try {
				$normalized[$field] = match ($field) {
					'tripId' => $this->tripId($value, $current),
					'label' => $this->label($value),
					'category' => $this->category($value),
					'quantity' => $this->quantity($value),
					'checked' => is_bool($value) ? $value : throw new \DomainException('must be a boolean'),
					'position' => $this->position($value),
					default => throw new \DomainException('unknown field'),
				};
			} catch (\DomainException $e) {
				$errors[$field] = $e->getMessage();
			}
		}

		if ($current === null) {
			if (!array_key_exists('tripId', $fields)) {
				$errors['tripId'] = 'required';
			}
			if (!array_key_exists('label', $fields)) {
				$errors['label'] = 'required';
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
			'category' => '',
			'quantity' => 1,
			'checked' => false,
			'position' => 0,
		];
	}

	#[\Override]
	public function coupledFields(): array {
		return [];
	}

	private function tripId(mixed $value, ?ChecklistItem $current): string {
		if (!is_string($value) || !Uuid::isV7($value)) {
			throw new \DomainException('must be a lowercase UUID v7');
		}
		if ($current !== null && $value !== $current->tripId) {
			throw new \DomainException('cannot be changed');
		}
		return $value;
	}

	private function label(mixed $value): string {
		return NameField::trimmed($value, self::MAX_LABEL_LENGTH)
			?? throw new \DomainException('must be between 1 and ' . self::MAX_LABEL_LENGTH . ' characters');
	}

	private function category(mixed $value): string {
		if ($value === null) {
			return '';
		}
		if (!is_string($value)) {
			throw new \DomainException('must be a string');
		}
		$trimmed = trim($value);
		if (mb_strlen($trimmed) > self::MAX_CATEGORY_LENGTH) {
			throw new \DomainException('must be at most ' . self::MAX_CATEGORY_LENGTH . ' characters');
		}
		return $trimmed;
	}

	private function quantity(mixed $value): int {
		if (!is_int($value) || $value < self::MIN_QUANTITY || $value > self::MAX_QUANTITY) {
			throw new \DomainException('must be an integer between ' . self::MIN_QUANTITY . ' and ' . self::MAX_QUANTITY);
		}
		return $value;
	}

	private function position(mixed $value): int {
		if (!is_int($value) || $value < 0 || $value > self::MAX_POSITION) {
			throw new \DomainException('must be an integer between 0 and ' . self::MAX_POSITION);
		}
		return $value;
	}
}
