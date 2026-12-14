<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync\Validator;

use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Uuid;

/**
 * Pure (no DB) validation of trip photo fields. Trip photos are created by the server when
 * files are imported (TripPhotoImporter), which also reads where and when they were taken;
 * clients can only hide or delete them.
 */
final class TripPhotoValidator implements EntityValidator {
	private const array SERVER_MANAGED = ['tripId', 'fileId', 'externalSource', 'externalId', 'takenAt', 'latitude', 'longitude'];

	#[\Override]
	public function validate(array $fields, ?SyncEntity $current): array {
		if ($current === null) {
			throw new ValidationFailed(['type' => 'trip photos are created by the server']);
		}
		if (!$current instanceof TripPhoto) {
			throw new \InvalidArgumentException('TripPhotoValidator only validates trip photos');
		}

		$errors = [];
		$normalized = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($fields as $field => $value) {
			if ($field === 'hidden' && is_bool($value)) {
				$normalized[$field] = $value;
			} elseif ($field === 'hidden') {
				$errors[$field] = 'must be a boolean';
			} elseif ($field === 'stopId' && ($value === null || (is_string($value) && Uuid::isV7($value)))) {
				$normalized[$field] = $value;
			} elseif ($field === 'stopId') {
				$errors[$field] = 'must be null or a lowercase UUID v7';
			} else {
				$errors[$field] = in_array($field, self::SERVER_MANAGED, true) ? 'is set by the server' : 'unknown field';
			}
		}

		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return $normalized;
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
