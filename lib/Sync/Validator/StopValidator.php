<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync\Validator;

use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Uuid;

/**
 * Pure (no DB) validation of stop fields. The trip must also be a live trip of the user
 * (StopGuard).
 */
final class StopValidator implements EntityValidator {
	public const int MAX_NAME_LENGTH = 255;

	#[\Override]
	public function validate(array $fields, ?SyncEntity $current): array {
		if ($current !== null && !$current instanceof Stop) {
			throw new \InvalidArgumentException('StopValidator only validates stops');
		}
		$errors = [];
		$normalized = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($fields as $field => $value) {
			try {
				$normalized[$field] = match ($field) {
					'tripId' => $this->tripId($value, $current),
					'name' => $this->name($value),
					default => throw new \DomainException('unknown field'),
				};
			} catch (\DomainException $e) {
				$errors[$field] = $e->getMessage();
			}
		}
		if ($current === null && !array_key_exists('tripId', $fields)) {
			$errors['tripId'] = 'required';
		}
		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return $normalized;
	}

	#[\Override]
	public function defaults(): array {
		return ['name' => null];
	}

	#[\Override]
	public function coupledFields(): array {
		return [];
	}

	private function tripId(mixed $value, ?Stop $current): string {
		if (!is_string($value) || !Uuid::isV7($value)) {
			throw new \DomainException('must be a lowercase UUID v7');
		}
		if ($current !== null && $current->tripId !== $value) {
			throw new \DomainException('is immutable');
		}
		return $value;
	}

	private function name(mixed $value): ?string {
		if ($value === null) {
			return null;
		}
		return NameField::trimmed($value, self::MAX_NAME_LENGTH)
			?? throw new \DomainException('must be null or 1-' . self::MAX_NAME_LENGTH . ' characters');
	}
}
