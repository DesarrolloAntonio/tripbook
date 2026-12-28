<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync\Validator;

use OCA\Tripbook\Db\ChecklistTemplate;
use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Exception\ValidationFailed;

/**
 * Pure (no DB) validation of checklist template fields.
 *
 * Limits: name 1..120 chars, 0..200 items per template (each with label 1..200 chars,
 * category 0..64 chars, quantity 1..999). The entire `items` list is treated as a single field
 * for sync conflict detection. The 50-template per-user limit is enforced by
 * ChecklistTemplateGuard.
 */
final class ChecklistTemplateValidator implements EntityValidator {
	public const int MAX_NAME_LENGTH = 120;
	public const int MAX_ITEMS = 200;

	#[\Override]
	public function validate(array $fields, ?SyncEntity $current): array {
		if ($current !== null && !$current instanceof ChecklistTemplate) {
			throw new \InvalidArgumentException('ChecklistTemplateValidator only validates checklist templates');
		}

		$errors = [];
		$normalized = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($fields as $field => $value) {
			try {
				$normalized[$field] = match ($field) {
					'name' => $this->name($value),
					'items' => self::normalizeItems($value),
					default => throw new \DomainException('unknown field'),
				};
			} catch (\DomainException $e) {
				$errors[$field] = $e->getMessage();
			}
		}

		if ($current === null && !array_key_exists('name', $fields)) {
			$errors['name'] = 'required';
		}

		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return $normalized;
	}

	#[\Override]
	public function defaults(): array {
		return ['items' => []];
	}

	#[\Override]
	public function coupledFields(): array {
		return [];
	}

	private function name(mixed $value): string {
		return NameField::trimmed($value, self::MAX_NAME_LENGTH)
			?? throw new \DomainException('must be between 1 and ' . self::MAX_NAME_LENGTH . ' characters');
	}

	/**
	 * Validates and normalizes a list of template items.
	 *
	 * @return list<array{category: string, label: string, quantity: int}>
	 * @throws \DomainException
	 */
	public static function normalizeItems(mixed $value): array {
		if (!is_array($value) || !array_is_list($value)) {
			throw new \DomainException('must be a list of items');
		}
		if (count($value) > self::MAX_ITEMS) {
			throw new \DomainException('cannot contain more than ' . self::MAX_ITEMS . ' items');
		}

		$normalized = [];
		/** @var mixed $raw */
		foreach ($value as $index => $raw) {
			if (!is_array($raw)) {
				throw new \DomainException('item ' . $index . ' must be an object');
			}
			/** @var mixed $rawLabel */
			$rawLabel = $raw['label'] ?? '';
			$label = NameField::trimmed($rawLabel, ChecklistItemValidator::MAX_LABEL_LENGTH);
			if ($label === null) {
				throw new \DomainException('item ' . $index . ' label must be between 1 and ' . ChecklistItemValidator::MAX_LABEL_LENGTH . ' characters');
			}

			/** @var mixed $rawCategory */
			$rawCategory = $raw['category'] ?? '';
			if ($rawCategory === null) {
				$rawCategory = '';
			}
			if (!is_string($rawCategory)) {
				throw new \DomainException('item ' . $index . ' category must be a string');
			}
			$category = trim($rawCategory);
			if (mb_strlen($category) > ChecklistItemValidator::MAX_CATEGORY_LENGTH) {
				throw new \DomainException('item ' . $index . ' category must be at most ' . ChecklistItemValidator::MAX_CATEGORY_LENGTH . ' characters');
			}

			/** @var mixed $rawQty */
			$rawQty = $raw['quantity'] ?? 1;
			if (!is_int($rawQty) || $rawQty < ChecklistItemValidator::MIN_QUANTITY || $rawQty > ChecklistItemValidator::MAX_QUANTITY) {
				throw new \DomainException('item ' . $index . ' quantity must be between ' . ChecklistItemValidator::MIN_QUANTITY . ' and ' . ChecklistItemValidator::MAX_QUANTITY);
			}

			$normalized[] = [
				'category' => $category,
				'label' => $label,
				'quantity' => $rawQty,
			];
		}

		return $normalized;
	}
}
