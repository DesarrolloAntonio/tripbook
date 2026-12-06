<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Sync;

use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Validator\TripPhotoValidator;
use PHPUnit\Framework\TestCase;

final class TripPhotoValidatorTest extends TestCase {
	/**
	 * @param array<string, mixed> $fields
	 * @return array<string, string>
	 */
	private function errors(array $fields, ?TripPhoto $current): array {
		try {
			(new TripPhotoValidator())->validate($fields, $current);
		} catch (ValidationFailed $e) {
			return $e->errors;
		}
		return [];
	}

	private function photo(): TripPhoto {
		$photo = new TripPhoto();
		$photo->tripId = '01a23c46-e584-73dd-a756-17d9fd8b4787';
		$photo->fileId = 42;
		$photo->hidden = false;
		return $photo;
	}

	public function testClientsCannotCreateTripPhotos(): void {
		$this->assertSame(['type' => 'trip photos are created by the server'], $this->errors(['hidden' => false], null));
	}

	public function testOnlyHiddenCanChangeAndItIsABoolean(): void {
		$this->assertSame(['hidden' => true], (new TripPhotoValidator())->validate(['hidden' => true], $this->photo()));
		$this->assertArrayHasKey('hidden', $this->errors(['hidden' => 1], $this->photo()));
	}

	public function testServerManagedAndUnknownFieldsAreRejected(): void {
		$errors = $this->errors(['tripId' => 'x', 'fileId' => 1, 'takenAt' => '2026-08-12T10:00:00', 'latitude' => 1.0, 'longitude' => 2.0, 'caption' => 'c'], $this->photo());
		foreach (['tripId', 'fileId', 'takenAt', 'latitude', 'longitude'] as $field) {
			$this->assertSame('is set by the server', $errors[$field]);
		}
		$this->assertSame('unknown field', $errors['caption']);
	}
}
