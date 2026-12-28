<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Service\TripBookings;
use PHPUnit\Framework\TestCase;

final class TripBookingsTest extends TestCase {
	public function testValidateFieldsNormalizesValidBooking(): void {
		$clean = TripBookings::validateFields([
			'kind' => 'flight',
			'title' => '  IB3162 MAD -> LIS  ',
			'startDate' => '2026-08-12',
			'startTime' => '09:30',
			'endDate' => '2026-08-12',
			'endTime' => '10:45',
			'location' => '  Terminal 4  ',
			'provider' => '  Iberia  ',
			'confirmationCode' => '  AB12CD  ',
			'url' => 'https://iberia.example/booking',
			'notes' => '  Window seat  ',
			'fileIds' => [12, 12, 42],
		]);

		$this->assertSame('flight', $clean['kind']);
		$this->assertSame('IB3162 MAD -> LIS', $clean['title']);
		$this->assertSame('2026-08-12', $clean['startDate']);
		$this->assertSame('09:30', $clean['startTime']);
		$this->assertSame('Terminal 4', $clean['location']);
		$this->assertSame('Iberia', $clean['provider']);
		$this->assertSame('AB12CD', $clean['confirmationCode']);
		$this->assertSame('https://iberia.example/booking', $clean['url']);
		$this->assertSame('Window seat', $clean['notes']);
		$this->assertSame([12, 42], $clean['fileIds']);
	}

	public function testValidateFieldsRejectsInvalidKindDatesTimesUrlsAndFiles(): void {
		try {
			TripBookings::validateFields([
				'kind' => 'spaceship',
				'title' => '   ',
				'startDate' => '2026-08-15',
				'endDate' => '2026-08-10',
				'startTime' => '25:99',
				'url' => 'javascript:alert(1)',
				'fileIds' => [-5],
			]);
			$this->fail('Expected ValidationFailed');
		} catch (ValidationFailed $e) {
			$this->assertArrayHasKey('kind', $e->errors);
			$this->assertArrayHasKey('title', $e->errors);
			$this->assertArrayHasKey('endDate', $e->errors);
			$this->assertArrayHasKey('startTime', $e->errors);
			$this->assertArrayHasKey('url', $e->errors);
			$this->assertArrayHasKey('fileIds', $e->errors);
		}
	}
}
