<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Sync;

use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\StorableText;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

final class StorableTextTest extends TestCase {
	private const array FIELDS = ['name' => 'Café ☀', 'icon' => '🏰', 'tags' => ['plain', 'with 🍷'], 'rating' => 4, 'link' => null];

	private function text(bool $fourBytes): StorableText {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('supports4ByteText')->willReturn($fourBytes);
		return new StorableText($connection);
	}

	public function testADatabaseWithoutFourByteTextRefusesTheFieldsThatHoldIt(): void {
		try {
			$this->text(false)->check(self::FIELDS);
			$this->fail('Expected ValidationFailed');
		} catch (ValidationFailed $e) {
			$this->assertSame(['icon', 'tags'], array_keys($e->errors), 'accents and 3-byte symbols are stored by any database');
		}
	}

	public function testAnyOtherDatabaseTakesEveryText(): void {
		$this->text(true)->check(self::FIELDS);
		$this->text(false)->check(['name' => 'Café ☀', 'tags' => ['plain']]);
		$this->addToAssertionCount(2);
	}
}
