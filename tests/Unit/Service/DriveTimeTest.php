<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Service\DriveTime;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DriveTimeTest extends TestCase {
	/** @return array<string, array{int, string}> */
	public static function durations(): array {
		return [
			'minutes only' => [2400, '40 min'],
			'hours and minutes' => [4800, '1 h 20 min'],
			'whole hours' => [7200, '2 h'],
			'rounded to the minute' => [3629, '1 h'],
			'under a minute' => [20, '0 min'],
		];
	}

	#[DataProvider('durations')]
	public function testFormat(int $seconds, string $expected): void {
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('n')->willReturnCallback(static fn (string $singular, string $plural, int $count): string => str_replace('%n', (string)$count, $singular));

		$this->assertSame($expected, (new DriveTime($l10n))->format($seconds));
	}
}
