<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync\Validator;

use OCA\Tripbook\Db\Category;
use OCA\Tripbook\Db\Collection;
use OCA\Tripbook\Db\Membership;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Exception\ValidationFailed;

/**
 * Pure (no DB) validation of collection fields.
 */
final class CollectionValidator implements EntityValidator {
	#[\Override]
	public function validate(array $fields, Place|Collection|Membership|Photo|Category|null $current): array {
		if ($current !== null && !$current instanceof Collection) {
			throw new \InvalidArgumentException('CollectionValidator only validates collections');
		}

		$errors = [];
		$normalized = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($fields as $field => $value) {
			if ($field !== 'name' && $field !== 'description') {
				$errors[$field] = 'unknown field';
			} elseif ($value !== null && (!is_string($value) || !mb_check_encoding($value, 'UTF-8'))) {
				$errors[$field] = 'must be a UTF-8 string';
			} elseif ($field === 'name') {
				$name = is_string($value) ? trim($value) : '';
				if (mb_strlen($name) < 1 || mb_strlen($name) > 255) {
					$errors['name'] = 'must be 1-255 characters';
				}
				$normalized['name'] = $name;
			} elseif (is_string($value) && mb_strlen($value) > PlaceValidator::MAX_DESCRIPTION_LENGTH) {
				$errors['description'] = 'must be at most ' . PlaceValidator::MAX_DESCRIPTION_LENGTH . ' characters';
			} else {
				$normalized['description'] = $value;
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
		return ['description' => null];
	}

	#[\Override]
	public function coupledFields(): array {
		return [];
	}
}
