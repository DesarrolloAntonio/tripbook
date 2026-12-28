<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Service\TripChecklists;
use PHPUnit\Framework\TestCase;

final class TripChecklistsTest extends TestCase {
	public function testValidateItemFieldsTrimsAndAcceptsValidInput(): void {
		[$label, $category, $quantity] = TripChecklists::validateItemFields('  Passport  ', '  Documents  ', 2);

		$this->assertSame('Passport', $label);
		$this->assertSame('Documents', $category);
		$this->assertSame(2, $quantity);
	}

	public function testValidateItemFieldsRejectsBlankLabelTooLongCategoryAndBadQuantity(): void {
		try {
			TripChecklists::validateItemFields('   ', str_repeat('a', 65), 0);
			$this->fail('Expected ValidationFailed');
		} catch (ValidationFailed $e) {
			$this->assertArrayHasKey('label', $e->errors);
			$this->assertArrayHasKey('category', $e->errors);
			$this->assertArrayHasKey('quantity', $e->errors);
		}
	}

	public function testValidateBatchNormalizesItemsAndRejectsEmptyOrMalformedInput(): void {
		$items = TripChecklists::validateBatch([
			['label' => ' Charger ', 'category' => ' Tech ', 'quantity' => 2],
			['label' => 'Passport'],
		]);

		$this->assertSame([
			['category' => 'Tech', 'label' => 'Charger', 'quantity' => 2],
			['category' => '', 'label' => 'Passport', 'quantity' => 1],
		], $items);

		$this->expectException(ValidationFailed::class);
		TripChecklists::validateBatch([]);
	}
}
