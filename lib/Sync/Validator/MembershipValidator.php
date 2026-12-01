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
use OCA\Tripbook\Sync\Uuid;

/**
 * Pure (no DB) validation of membership fields. placeId and collectionId are required on
 * create and immutable afterwards (resubmitting the same value is fine).
 */
final class MembershipValidator implements EntityValidator {
	private const array FIELDS = ['placeId', 'collectionId'];

	#[\Override]
	public function validate(array $fields, Place|Collection|Membership|Photo|Category|null $current): array {
		if ($current !== null && !$current instanceof Membership) {
			throw new \InvalidArgumentException('MembershipValidator only validates memberships');
		}

		$errors = [];
		$normalized = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($fields as $field => $value) {
			if (!in_array($field, self::FIELDS, true)) {
				$errors[$field] = 'unknown field';
			} elseif (!is_string($value) || !Uuid::isV7($value)) {
				$errors[$field] = 'must be a lowercase UUID v7';
			} elseif ($current !== null && $value !== $this->currentValue($current, $field)) {
				$errors[$field] = 'is immutable';
			} else {
				$normalized[$field] = $value;
			}
		}
		if ($current === null) {
			foreach (self::FIELDS as $field) {
				if (!array_key_exists($field, $fields)) {
					$errors[$field] = 'required';
				}
			}
		}

		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return $normalized;
	}

	private function currentValue(Membership $current, string $field): string {
		return $field === 'placeId' ? $current->placeId : $current->collectionId;
	}

	#[\Override]
	public function defaults(): array {
		return [];
	}

	#[\Override]
	public function coupledFields(): array {
		return [];
	}
}
