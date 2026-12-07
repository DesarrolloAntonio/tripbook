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
 * Pure (no DB) validation of stop fields. The trip must also be a live trip of the user, and
 * the place a live place of theirs (StopGuard).
 */
final class StopValidator implements EntityValidator {
	public const int MAX_NAME_LENGTH = 255;
	public const int MAX_POSITION = 100_000;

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
					'placeId' => $this->placeId($value),
					'match' => $this->match($value),
					'note' => TripFields::markdownText($value),
					'date' => TripFields::calendarDate($value),
					'latitude' => CoordinateField::latitude($value),
					'longitude' => CoordinateField::longitude($value),
					'position' => $this->position($value),
					default => throw new \DomainException('unknown field'),
				};
			} catch (\DomainException $e) {
				$errors[$field] = $e->getMessage();
			}
		}
		if ($current === null && !array_key_exists('tripId', $fields)) {
			$errors['tripId'] = 'required';
		}
		$errors += $this->halfLinked($normalized, $errors, $current);
		$errors += CoordinateField::pairErrors($normalized, $errors, $current?->latitude, $current?->longitude);
		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return $normalized;
	}

	#[\Override]
	public function defaults(): array {
		return ['name' => null, 'placeId' => null, 'match' => null, 'note' => null, 'date' => null, 'latitude' => null, 'longitude' => null, 'position' => null];
	}

	#[\Override]
	public function coupledFields(): array {
		return [['placeId', 'match'], ['latitude', 'longitude']];
	}

	/**
	 * The place and the decision about it, as they would be after the write, are both set or both null.
	 *
	 * @param array<string, mixed> $normalized
	 * @param array<string, string> $errors of the fields on their own
	 * @return array<string, string>
	 */
	private function halfLinked(array $normalized, array $errors, ?Stop $current): array {
		if (isset($errors['placeId']) || isset($errors['match'])) {
			return [];
		}
		/** @psalm-suppress MixedAssignment */
		$placeId = array_key_exists('placeId', $normalized) ? $normalized['placeId'] : $current?->placeId;
		/** @psalm-suppress MixedAssignment */
		$match = array_key_exists('match', $normalized) ? $normalized['match'] : $current?->match;
		if (($placeId === null) === ($match === null)) {
			return [];
		}
		return array_fill_keys(['placeId', 'match'], 'placeId and match must be both set or both null');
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

	private function placeId(mixed $value): ?string {
		if ($value !== null && (!is_string($value) || !Uuid::isV7($value))) {
			throw new \DomainException('must be null or a lowercase UUID v7');
		}
		return $value;
	}

	private function match(mixed $value): ?string {
		if ($value !== null && !in_array($value, Stop::MATCHES, true)) {
			throw new \DomainException('must be null, ' . implode(' or ', Stop::MATCHES));
		}
		/** @var ?string $value */
		return $value;
	}

	private function name(mixed $value): ?string {
		if ($value === null) {
			return null;
		}
		return NameField::trimmed($value, self::MAX_NAME_LENGTH)
			?? throw new \DomainException('must be null or 1-' . self::MAX_NAME_LENGTH . ' characters');
	}

	private function position(mixed $value): ?int {
		if ($value === null) {
			return null;
		}
		if (!is_int($value) || $value < 0 || $value > self::MAX_POSITION) {
			throw new \DomainException('must be null or an integer 0-' . self::MAX_POSITION);
		}
		return $value;
	}
}
