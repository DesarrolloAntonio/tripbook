<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Sync;

use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Validator\StopValidator;
use PHPUnit\Framework\TestCase;

final class StopValidatorTest extends TestCase {
	private const string TRIP_ID = '01a23c46-e584-73dd-a756-17d9fd8b4787';
	private const string OTHER_TRIP_ID = '01a23c46-e584-73dd-a756-17d9fd8b4788';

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

	public function testANewStopNeedsItsTripAndMayComeWithoutAName(): void {
		$this->assertSame(['tripId' => 'required'], $this->errors(['name' => 'Geysir']));
		$this->assertSame(['tripId' => self::TRIP_ID], (new StopValidator())->validate(['tripId' => self::TRIP_ID], null));
		$this->assertSame(['name' => null], (new StopValidator())->defaults());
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

	public function testUnknownFieldsAreRejected(): void {
		$this->assertSame(['latitude' => 'unknown field'], $this->errors(['latitude' => 64.3], $this->stop()));
	}
}
