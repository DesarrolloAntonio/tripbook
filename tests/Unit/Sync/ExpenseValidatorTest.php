<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Sync;

use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripExpense;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\Validator\ExpenseValidator;
use OCA\Tripbook\Sync\Validator\TripValidator;
use PHPUnit\Framework\TestCase;

final class ExpenseValidatorTest extends TestCase {
	private ExpenseValidator $validator;
	private TripValidator $tripValidator;

	protected function setUp(): void {
		$this->validator = new ExpenseValidator();
		$this->tripValidator = new TripValidator();
	}

	public function testValidatesAndNormalizesExpenseOnCreate(): void {
		$tripId = Uuid::v7();
		$bookingId = Uuid::v7();
		$normalized = $this->validator->validate([
			'tripId' => $tripId,
			'category' => 'food',
			'title' => '  Dinner in Zermatt  ',
			'amount' => 42.567,
			'currency' => ' eur ',
			'date' => '2026-08-12',
			'notes' => '  Fondue for two  ',
			'bookingId' => $bookingId,
			'fileIds' => [12, 34],
			'position' => 2,
		], null);

		$this->assertSame($tripId, $normalized['tripId']);
		$this->assertSame('food', $normalized['category']);
		$this->assertSame('Dinner in Zermatt', $normalized['title']);
		$this->assertSame(42.57, $normalized['amount']);
		$this->assertSame('EUR', $normalized['currency']);
		$this->assertSame('2026-08-12', $normalized['date']);
		$this->assertSame('Fondue for two', $normalized['notes']);
		$this->assertSame($bookingId, $normalized['bookingId']);
		$this->assertSame([12, 34], $normalized['fileIds']);
		$this->assertSame(2, $normalized['position']);
		$this->assertSame([['amount', 'currency']], $this->validator->coupledFields());
	}

	public function testRejectsMissingRequiredFieldsOnCreate(): void {
		try {
			$this->validator->validate([], null);
			$this->fail('Expected ValidationFailed');
		} catch (ValidationFailed $e) {
			$this->assertArrayHasKey('tripId', $e->errors);
			$this->assertArrayHasKey('title', $e->errors);
			$this->assertArrayHasKey('amount', $e->errors);
			$this->assertArrayHasKey('currency', $e->errors);
		}
	}

	public function testRejectsInvalidExpenseFieldsAndImmutableTripId(): void {
		$current = new TripExpense();
		$current->tripId = Uuid::v7();

		try {
			$this->validator->validate([
				'tripId' => Uuid::v7(),
				'category' => 'crypto',
				'title' => '   ',
				'amount' => 0,
				'currency' => 'EURO',
				'date' => '12/08/2026',
				'bookingId' => 'not-a-uuid',
				'fileIds' => [0],
				'attachments' => [],
				'position' => -1,
			], $current);
			$this->fail('Expected ValidationFailed');
		} catch (ValidationFailed $e) {
			foreach (['tripId', 'category', 'title', 'amount', 'currency', 'date', 'bookingId', 'fileIds', 'attachments', 'position'] as $field) {
				$this->assertArrayHasKey($field, $e->errors, 'Expected error on ' . $field);
			}
		}
	}

	public function testRejectsTooManyReceipts(): void {
		try {
			$this->validator->validate([
				'tripId' => Uuid::v7(),
				'title' => 'Big receipt bundle',
				'amount' => 10,
				'currency' => 'EUR',
				'fileIds' => range(1, ExpenseValidator::MAX_ATTACHMENTS + 1),
			], null);
			$this->fail('Expected ValidationFailed');
		} catch (ValidationFailed $e) {
			$this->assertArrayHasKey('fileIds', $e->errors);
		}
	}

	public function testTripBudgetValidationAndCoupledFields(): void {
		$this->assertContains(['budgetAmount', 'budgetCurrency'], $this->tripValidator->coupledFields());

		$created = $this->tripValidator->validate([
			'name' => 'Alps',
			'budgetAmount' => 1500.555,
			'budgetCurrency' => 'chf',
		], null);
		$this->assertSame(1500.56, $created['budgetAmount']);
		$this->assertSame('CHF', $created['budgetCurrency']);

		// Amount without currency fails.
		try {
			$this->tripValidator->validate(['name' => 'Alps', 'budgetAmount' => 500], null);
			$this->fail('Expected ValidationFailed');
		} catch (ValidationFailed $e) {
			$this->assertArrayHasKey('budgetCurrency', $e->errors);
		}

		// Clearing both on an existing trip succeeds.
		$existing = new Trip();
		$existing->budgetAmount = 1000.0;
		$existing->budgetCurrency = 'EUR';
		$cleared = $this->tripValidator->validate(['budgetAmount' => null, 'budgetCurrency' => null], $existing);
		$this->assertNull($cleared['budgetAmount']);
		$this->assertNull($cleared['budgetCurrency']);

		// Clearing only currency while budgetAmount remains set fails.
		try {
			$this->tripValidator->validate(['budgetCurrency' => null], $existing);
			$this->fail('Expected ValidationFailed');
		} catch (ValidationFailed $e) {
			$this->assertArrayHasKey('budgetCurrency', $e->errors);
		}
	}
}
