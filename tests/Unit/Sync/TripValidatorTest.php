<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Sync;

use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCA\Tripbook\Sync\Validator\TripValidator;
use PHPUnit\Framework\TestCase;

final class TripValidatorTest extends TestCase {
	/**
	 * @param array<string, mixed> $fields
	 * @return array<string, string>
	 */
	private function errors(array $fields, ?Trip $current = null): array {
		try {
			(new TripValidator())->validate($fields, $current);
		} catch (ValidationFailed $e) {
			return $e->errors;
		}
		return [];
	}

	private function trip(?string $startDate, ?string $endDate): Trip {
		$trip = new Trip();
		$trip->name = 'Iceland';
		$trip->startDate = $startDate;
		$trip->endDate = $endDate;
		return $trip;
	}

	public function testNameIsRequiredTrimmedAndOneToTwoHundredFiftyFiveCharacters(): void {
		$validator = new TripValidator();
		$this->assertSame(['name' => 'Iceland'], $validator->validate(['name' => ' Iceland '], null));
		$this->assertSame('required', $this->errors([])['name']);
		$this->assertArrayHasKey('name', $this->errors(['name' => '  ']));
		$this->assertArrayHasKey('name', $this->errors(['name' => str_repeat('a', 256)]));
		$this->assertSame([], $this->errors(['name' => str_repeat('é', 255)]));
	}

	public function testDatesAreNullOrRealCalendarDates(): void {
		$validator = new TripValidator();
		$this->assertSame(['name' => 'T', 'startDate' => '2026-08-12', 'endDate' => null], $validator->validate(['name' => 'T', 'startDate' => '2026-08-12', 'endDate' => null], null));
		$this->assertArrayHasKey('startDate', $this->errors(['name' => 'T', 'startDate' => '2026-02-30']));
		$this->assertArrayHasKey('startDate', $this->errors(['name' => 'T', 'startDate' => '12/08/2026']));
		$this->assertArrayHasKey('endDate', $this->errors(['name' => 'T', 'endDate' => 20260812]));
	}

	public function testTheEndIsNotBeforeTheStartAlsoAgainstTheStoredDate(): void {
		$this->assertArrayHasKey('endDate', $this->errors(['name' => 'T', 'startDate' => '2026-08-12', 'endDate' => '2026-08-11']));
		$this->assertSame([], $this->errors(['name' => 'T', 'startDate' => '2026-08-12', 'endDate' => '2026-08-12']));
		$this->assertArrayHasKey('endDate', $this->errors(['endDate' => '2026-08-01'], $this->trip('2026-08-12', null)));
		$this->assertArrayHasKey('startDate', $this->errors(['startDate' => '2026-08-20'], $this->trip(null, '2026-08-19')));
	}

	public function testNotesAreNullOrAtMostTheDescriptionLimit(): void {
		$this->assertSame([], $this->errors(['name' => 'T', 'notes' => null]));
		$this->assertSame([], $this->errors(['name' => 'T', 'notes' => str_repeat('a', PlaceValidator::MAX_DESCRIPTION_LENGTH)]));
		$this->assertArrayHasKey('notes', $this->errors(['name' => 'T', 'notes' => str_repeat('a', PlaceValidator::MAX_DESCRIPTION_LENGTH + 1)]));
	}

	public function testDayNotesAreNullOrAMapOfCalendarDatesToMarkdown(): void {
		$validator = new TripValidator();
		$this->assertSame(['name' => 'T', 'dayNotes' => ['2026-08-12' => 'Arrived late']], $validator->validate(['name' => 'T', 'dayNotes' => ['2026-08-12' => 'Arrived late', '2026-08-13' => '   ']], null));
		$this->assertSame(['name' => 'T', 'dayNotes' => null], $validator->validate(['name' => 'T', 'dayNotes' => []], null));
		$this->assertSame(['name' => 'T', 'dayNotes' => null], $validator->validate(['name' => 'T', 'dayNotes' => ['2026-08-12' => '']], null));
		$this->assertArrayHasKey('dayNotes', $this->errors(['name' => 'T', 'dayNotes' => 'not an array']));
		$this->assertArrayHasKey('dayNotes', $this->errors(['name' => 'T', 'dayNotes' => ['2026-02-30' => 'Bad date']]));
		$this->assertArrayHasKey('dayNotes', $this->errors(['name' => 'T', 'dayNotes' => ['2026-08-12' => 42]]));
		$this->assertArrayHasKey('dayNotes', $this->errors(['name' => 'T', 'dayNotes' => ['2026-08-12' => str_repeat('a', PlaceValidator::MAX_DESCRIPTION_LENGTH + 1)]]));
	}

	public function testCoverIsNullOrAUuid(): void {
		$this->assertSame([], $this->errors(['name' => 'T', 'coverPhotoId' => null]));
		$this->assertSame([], $this->errors(['name' => 'T', 'coverPhotoId' => Uuid::v7()]));
		$this->assertArrayHasKey('coverPhotoId', $this->errors(['name' => 'T', 'coverPhotoId' => 'cover']));
	}

	public function testSourceIsSetByTheServerAndUnknownFieldsAreRejected(): void {
		$errors = $this->errors(['name' => 'T', 'source' => ['kind' => 'album', 'ref' => 'Iceland'], 'colour' => 'red']);
		$this->assertSame('is set by the server', $errors['source']);
		$this->assertSame('unknown field', $errors['colour']);
	}

	public function testDefaultsAndCoupledDates(): void {
		$validator = new TripValidator();
		$this->assertSame(['startDate' => null, 'endDate' => null, 'notes' => null, 'dayNotes' => null, 'coverPhotoId' => null, 'source' => null, 'budgetAmount' => null, 'budgetCurrency' => null], $validator->defaults());
		$this->assertSame([['startDate', 'endDate'], ['budgetAmount', 'budgetCurrency']], $validator->coupledFields());
	}
}
