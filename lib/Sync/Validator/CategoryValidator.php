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
 * Pure (no DB) validation of custom category fields. Names need not be unique.
 */
final class CategoryValidator implements EntityValidator {
	public const int MAX_NAME_LENGTH = 64;

	#[\Override]
	public function validate(array $fields, Place|Collection|Membership|Photo|Category|null $current): array {
		if ($current !== null && !$current instanceof Category) {
			throw new \InvalidArgumentException('CategoryValidator only validates categories');
		}

		$errors = [];
		$normalized = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($fields as $field => $value) {
			try {
				$normalized[$field] = match ($field) {
					'name' => $this->name($value),
					'icon' => $this->icon($value),
					'color' => $this->oneOf($value, CategoryStyles::colors()),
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

	/** One of the icons of the list or an emoji. */
	private function icon(mixed $value): string {
		if (is_string($value) && CategoryStyles::isEmoji($value)) {
			return $value;
		}
		return $this->oneOf($value, CategoryStyles::icons());
	}

	#[\Override]
	public function defaults(): array {
		return ['icon' => CategoryStyles::icons()[0], 'color' => CategoryStyles::colors()[0]];
	}

	#[\Override]
	public function coupledFields(): array {
		return [];
	}

	private function name(mixed $value): string {
		if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
			throw new \DomainException('must be a UTF-8 string');
		}
		$name = trim($value);
		$length = mb_strlen($name);
		if ($length < 1 || $length > self::MAX_NAME_LENGTH) {
			throw new \DomainException('must be 1-' . self::MAX_NAME_LENGTH . ' characters');
		}
		return $name;
	}

	/** @param list<string> $allowed */
	private function oneOf(mixed $value, array $allowed): string {
		if (!is_string($value) || !in_array($value, $allowed, true)) {
			throw new \DomainException('must be one of: ' . implode(', ', $allowed));
		}
		return $value;
	}
}
