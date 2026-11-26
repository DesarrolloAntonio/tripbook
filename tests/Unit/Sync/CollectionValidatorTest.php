<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Tests\Unit\Sync;

use OCA\Viajes\Exception\ValidationFailed;
use OCA\Viajes\Sync\Validator\CollectionValidator;
use PHPUnit\Framework\TestCase;

final class CollectionValidatorTest extends TestCase {
	public function testDescriptionIsAtMostOneHundredThousandCharacters(): void {
		$validator = new CollectionValidator();
		$longest = str_repeat('é', 100_000);
		$this->assertSame($longest, $validator->validate(['name' => 'x', 'description' => $longest], null)['description']);
		$this->assertNull($validator->validate(['name' => 'x', 'description' => null], null)['description']);

		try {
			$validator->validate(['name' => 'x', 'description' => $longest . 'a'], null);
			$this->fail('expected ValidationFailed');
		} catch (ValidationFailed $e) {
			$this->assertArrayHasKey('description', $e->errors);
		}
	}
}
