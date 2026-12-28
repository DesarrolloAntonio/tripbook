<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Db\TripBooking;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\Validator\BookingValidator;
use PHPUnit\Framework\TestCase;

final class TripBookingsTest extends TestCase {
	public function testValidatorNormalizesValidBookingAndCoupledFields(): void {
		$validator = new BookingValidator();
		$tripId = Uuid::v7();
		$clean = $validator->validate([
			'tripId' => $tripId,
			'kind' => 'flight',
			'title' => '  IB3162 MAD -> LIS  ',
			'startDate' => '2026-08-12',
			'startTime' => '09:30',
			'endDate' => '2026-08-12',
			'endTime' => '10:45',
			'location' => '  Madrid (MAD)  ',
			'endLocation' => '  Lisbon (LIS)  ',
			'provider' => '  Iberia  ',
			'confirmationCode' => '  AB12CD  ',
			'url' => 'https://iberia.example/booking',
			'notes' => '  Window seat  ',
			'fileIds' => [12, 12, 42],
			'position' => 3,
		], null);

		$this->assertSame($tripId, $clean['tripId']);
		$this->assertSame('flight', $clean['kind']);
		$this->assertSame('IB3162 MAD -> LIS', $clean['title']);
		$this->assertSame('2026-08-12', $clean['startDate']);
		$this->assertSame('09:30', $clean['startTime']);
		$this->assertSame('Madrid (MAD)', $clean['location']);
		$this->assertSame('Lisbon (LIS)', $clean['endLocation']);
		$this->assertSame('Iberia', $clean['provider']);
		$this->assertSame('AB12CD', $clean['confirmationCode']);
		$this->assertSame('https://iberia.example/booking', $clean['url']);
		$this->assertSame('Window seat', $clean['notes']);
		$this->assertSame([12, 42], $clean['fileIds']);
		$this->assertSame(3, $clean['position']);
		$this->assertSame([['startDate', 'startTime', 'endDate', 'endTime']], $validator->coupledFields());
	}

	public function testDateLineAllowsPreviousDayForFlightAndFerryOnly(): void {
		$validator = new BookingValidator();
		$tripId = Uuid::v7();

		foreach (['flight', 'ferry'] as $kind) {
			$clean = $validator->validate([
				'tripId' => $tripId,
				'kind' => $kind,
				'title' => 'Tokyo -> Honolulu',
				'startDate' => '2026-07-10',
				'endDate' => '2026-07-09',
			], null);
			$this->assertSame('2026-07-09', $clean['endDate']);
		}

		// Two days earlier is rejected even for flights.
		try {
			$validator->validate([
				'tripId' => $tripId,
				'kind' => 'flight',
				'title' => 'Too early',
				'startDate' => '2026-07-10',
				'endDate' => '2026-07-08',
			], null);
			$this->fail('Expected ValidationFailed');
		} catch (ValidationFailed $e) {
			$this->assertArrayHasKey('endDate', $e->errors);
		}

		// One day earlier is rejected for lodging.
		try {
			$validator->validate([
				'tripId' => $tripId,
				'kind' => 'lodging',
				'title' => 'Hotel',
				'startDate' => '2026-07-10',
				'endDate' => '2026-07-09',
			], null);
			$this->fail('Expected ValidationFailed');
		} catch (ValidationFailed $e) {
			$this->assertArrayHasKey('endDate', $e->errors);
		}
	}

	public function testValidatorRejectsInvalidFieldsReadOnlyAttachmentsAndTripIdChange(): void {
		$validator = new BookingValidator();
		try {
			$validator->validate([
				'kind' => 'spaceship',
				'title' => '   ',
				'startDate' => '2026-08-15',
				'endDate' => '2026-08-10',
				'startTime' => '25:99',
				'url' => 'javascript:alert(1)',
				'fileIds' => [-5],
				'attachments' => [],
			], null);
			$this->fail('Expected ValidationFailed');
		} catch (ValidationFailed $e) {
			$this->assertArrayHasKey('tripId', $e->errors);
			$this->assertArrayHasKey('kind', $e->errors);
			$this->assertArrayHasKey('title', $e->errors);
			$this->assertArrayHasKey('startTime', $e->errors);
			$this->assertArrayHasKey('url', $e->errors);
			$this->assertArrayHasKey('fileIds', $e->errors);
			$this->assertArrayHasKey('attachments', $e->errors);
		}

		$current = new TripBooking();
		$current->tripId = Uuid::v7();
		try {
			$validator->validate(['tripId' => Uuid::v7()], $current);
			$this->fail('Expected ValidationFailed for tripId change');
		} catch (ValidationFailed $e) {
			$this->assertArrayHasKey('tripId', $e->errors);
		}
	}
}
