<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Autofill;

/**
 * The draft is stored in a JSON column, and MySQL's JSON type reorders the keys of an object
 * (shortest first); a JSON object has no order anyway. These compare objects strictly but
 * whatever the order of their keys; lists keep their order.
 */
trait AssertsJsonObjects {
	private static function assertSameObject(array $expected, mixed $actual, string $message = ''): void {
		self::assertIsArray($actual, $message);
		self::assertSame(self::sortedKeys($expected), self::sortedKeys($actual), $message);
	}

	private static function assertContainsObject(array $expected, array $actual): void {
		self::assertContains(self::sortedKeys($expected), array_map(static fn (mixed $item): mixed => is_array($item) ? self::sortedKeys($item) : $item, $actual));
	}

	private static function sortedKeys(array $value): array {
		$sorted = array_map(static fn (mixed $item): mixed => is_array($item) ? self::sortedKeys($item) : $item, $value);
		if (!array_is_list($sorted)) {
			ksort($sorted);
		}
		return $sorted;
	}
}
