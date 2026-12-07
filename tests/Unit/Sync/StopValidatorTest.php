<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Sync;

use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCA\Tripbook\Sync\Validator\StopValidator;
use PHPUnit\Framework\TestCase;

final class StopValidatorTest extends TestCase {
	private const string TRIP_ID = '01a23c46-e584-73dd-a756-17d9fd8b4787';
	private const string OTHER_TRIP_ID = '01a23c46-e584-73dd-a756-17d9fd8b4788';
	private const string PLACE_ID = '019a0000-0000-7000-8000-0000000000aa';

	/**
	 * @param array<string, mixed> $fields
	 * @return array<string, string>
	 */
	private function errors(array $fields, ?Stop $current = null): array {
		try {
			(new StopValidator())->validate($fields, $current);
		} catch (ValidationFailed $e) {
			return $e->errors;
		}
		return [];
	}

	private function stop(): Stop {
		$stop = new Stop();
		$stop->tripId = self::TRIP_ID;
		return $stop;
	}

	private function linkedStop(): Stop {
		$stop = $this->stop();
		$stop->placeId = self::PLACE_ID;
		$stop->match = 'confirmed';
		return $stop;
	}

	public function testANewStopNeedsItsTripAndMayComeWithoutAName(): void {
		$this->assertSame(['tripId' => 'required'], $this->errors(['name' => 'Geysir']));
		$this->assertSame(['tripId' => self::TRIP_ID], (new StopValidator())->validate(['tripId' => self::TRIP_ID], null));
		$this->assertSame(['name' => null, 'placeId' => null, 'match' => null, 'note' => null, 'date' => null], (new StopValidator())->defaults());
	}

	public function testTheTripIsAUuidAndNeverChanges(): void {
		$this->assertSame(['tripId' => 'must be a lowercase UUID v7'], $this->errors(['tripId' => 'iceland']));
		$this->assertSame(['tripId' => 'is immutable'], $this->errors(['tripId' => self::OTHER_TRIP_ID], $this->stop()));
		$this->assertSame([], $this->errors(['tripId' => self::TRIP_ID], $this->stop()));
	}

	public function testTheNameIsNullOrTrimmedAndOneToTwoHundredFiftyFiveCharacters(): void {
		$validator = new StopValidator();

		$this->assertSame(['name' => 'Geysir'], $validator->validate(['name' => '  Geysir '], $this->stop()));
		$this->assertSame(['name' => null], $validator->validate(['name' => null], $this->stop()));
		$this->assertSame(['name' => 'must be null or 1-255 characters'], $this->errors(['name' => '   '], $this->stop()));
		$this->assertSame(['name' => 'must be null or 1-255 characters'], $this->errors(['name' => str_repeat('a', 256)], $this->stop()));
		$this->assertSame(['name' => 'must be null or 1-255 characters'], $this->errors(['name' => 7], $this->stop()));
	}

	public function testThePlaceAndWhatTheUserDecidedAboutItComeTogether(): void {
		$validator = new StopValidator();
		$linked = ['placeId' => self::PLACE_ID, 'match' => 'confirmed'];

		$this->assertSame($linked, $validator->validate($linked, $this->stop()));
		$this->assertSame(['placeId' => self::PLACE_ID, 'match' => 'rejected'], $validator->validate(['placeId' => self::PLACE_ID, 'match' => 'rejected'], $this->stop()));
		$this->assertSame(['placeId' => null, 'match' => null], $validator->validate(['placeId' => null, 'match' => null], $this->linkedStop()));
		$both = 'placeId and match must be both set or both null';
		$this->assertSame(['placeId' => $both, 'match' => $both], $this->errors(['placeId' => self::PLACE_ID], $this->stop()));
		$this->assertSame(['placeId' => $both, 'match' => $both], $this->errors(['match' => null], $this->linkedStop()));
		$this->assertSame([], $this->errors(['match' => 'rejected'], $this->linkedStop()));
	}

	public function testThePlaceIsAUuidAndTheDecisionOneOfTwo(): void {
		$this->assertSame(['placeId' => 'must be null or a lowercase UUID v7'], $this->errors(['placeId' => 'geysir', 'match' => 'confirmed'], $this->stop()));
		$this->assertSame(['match' => 'must be null, confirmed or rejected'], $this->errors(['placeId' => self::PLACE_ID, 'match' => 'suggested'], $this->stop()));
	}

	public function testTheNoteIsNullOrMarkdownWithinTheLimitAndDateIsACalendarDate(): void {
		$validator = new StopValidator();
		$this->assertSame(['note' => 'Great views', 'date' => '2026-08-12'], $validator->validate(['note' => 'Great views', 'date' => '2026-08-12'], $this->stop()));
		$this->assertSame(['note' => null, 'date' => null], $validator->validate(['note' => null, 'date' => null], $this->stop()));
		$this->assertArrayHasKey('note', $this->errors(['note' => 123], $this->stop()));
		$this->assertArrayHasKey('note', $this->errors(['note' => str_repeat('a', PlaceValidator::MAX_DESCRIPTION_LENGTH + 1)], $this->stop()));
		$this->assertArrayHasKey('date', $this->errors(['date' => '2026-02-30'], $this->stop()));
		$this->assertArrayHasKey('date', $this->errors(['date' => 'Aug 12'], $this->stop()));
	}

	public function testUnknownFieldsAreRejected(): void {
		$this->assertSame(['latitude' => 'unknown field'], $this->errors(['latitude' => 64.3], $this->stop()));
	}
}
