<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Sync;

use OCA\Tripbook\Db\ChecklistItem;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\Validator\ChecklistItemValidator;
use OCA\Tripbook\Sync\Validator\ChecklistTemplateValidator;
use PHPUnit\Framework\TestCase;

final class ChecklistValidatorTest extends TestCase {
	public function testChecklistItemValidatorNormalizesAndEnforcesImmutability(): void {
		$validator = new ChecklistItemValidator();
		$tripId = Uuid::v7();
		$clean = $validator->validate([
			'tripId' => $tripId,
			'label' => '  Passport  ',
			'category' => '  Documents  ',
			'quantity' => 2,
			'checked' => true,
			'position' => 4,
		], null);

		$this->assertSame($tripId, $clean['tripId']);
		$this->assertSame('Passport', $clean['label']);
		$this->assertSame('Documents', $clean['category']);
		$this->assertSame(2, $clean['quantity']);
		$this->assertTrue($clean['checked']);
		$this->assertSame(4, $clean['position']);

		$existing = new ChecklistItem();
		$existing->tripId = $tripId;
		try {
			$validator->validate(['tripId' => Uuid::v7()], $existing);
			$this->fail('Expected ValidationFailed');
		} catch (ValidationFailed $e) {
			$this->assertArrayHasKey('tripId', $e->errors);
		}
	}

	public function testChecklistTemplateValidatorRequiresNameAndNormalizesItems(): void {
		$validator = new ChecklistTemplateValidator();
		$clean = $validator->validate([
			'name' => '  City break  ',
			'items' => [
				['label' => '  Charger ', 'category' => ' Tech ', 'quantity' => 1],
			],
		], null);

		$this->assertSame('City break', $clean['name']);
		$this->assertSame([['category' => 'Tech', 'label' => 'Charger', 'quantity' => 1]], $clean['items']);

		// Name-only create defaults items to [].
		$nameOnly = $validator->validate(['name' => 'Empty starter'], null);
		$this->assertSame('Empty starter', $nameOnly['name']);
		$this->assertSame(['items' => []], $validator->defaults());

		try {
			$validator->validate(['items' => [['label' => '']]], null);
			$this->fail('Expected ValidationFailed');
		} catch (ValidationFailed $e) {
			$this->assertArrayHasKey('name', $e->errors);
			$this->assertArrayHasKey('items', $e->errors);
		}
	}
}
