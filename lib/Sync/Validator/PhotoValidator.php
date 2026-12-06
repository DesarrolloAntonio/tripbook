<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync\Validator;

use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Uuid;

/**
 * Pure (no DB) validation of photo fields. placeId is required on create and immutable;
 * fileId and mime are set by the server when the content is uploaded, never by clients.
 */
final class PhotoValidator implements EntityValidator {
	/** What the column holds: a signed 32-bit integer. */
	public const int MAX_POSITION = 2_147_483_647;
	public const int MAX_CAPTION_LENGTH = 512;
	public const int MAX_ATTRIBUTION_LENGTH = 512;

	private const array SERVER_MANAGED = ['fileId', 'mime'];

	#[\Override]
	public function validate(array $fields, ?SyncEntity $current): array {
		if ($current !== null && !$current instanceof Photo) {
			throw new \InvalidArgumentException('PhotoValidator only validates photos');
		}

		$errors = [];
		$normalized = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($fields as $field => $value) {
			try {
				$normalized[$field] = match ($field) {
					'placeId' => $this->placeId($value, $current),
					'position' => is_int($value) && $value >= 0 && $value <= self::MAX_POSITION ? $value : throw new \DomainException('must be an integer from 0 to ' . self::MAX_POSITION),
					'caption' => $this->optionalText($value, self::MAX_CAPTION_LENGTH),
					'attribution' => $this->optionalText($value, self::MAX_ATTRIBUTION_LENGTH),
					'sourceUrl' => UrlField::validate($value),
					default => throw new \DomainException(in_array($field, self::SERVER_MANAGED, true)
						? 'is set by the server (upload the content instead)'
						: 'unknown field'),
				};
			} catch (\DomainException $e) {
				$errors[$field] = $e->getMessage();
			}
		}
		if ($current === null && !array_key_exists('placeId', $fields)) {
			$errors['placeId'] = 'required';
		}

		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return $normalized;
	}

	#[\Override]
	public function defaults(): array {
		return ['position' => 0, 'caption' => null, 'attribution' => null, 'sourceUrl' => null];
	}

	#[\Override]
	public function coupledFields(): array {
		return [];
	}

	private function placeId(mixed $value, ?Photo $current): string {
		if (!is_string($value) || !Uuid::isV7($value)) {
			throw new \DomainException('must be a lowercase UUID v7');
		}
		if ($current !== null && $value !== $current->placeId) {
			throw new \DomainException('is immutable');
		}
		return $value;
	}

	private function optionalText(mixed $value, int $maxLength): ?string {
		if ($value === null) {
			return null;
		}
		if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
			throw new \DomainException('must be null or a UTF-8 string');
		}
		if (mb_strlen($value) > $maxLength) {
			throw new \DomainException('must be at most ' . $maxLength . ' characters');
		}
		return $value;
	}
}
