<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Autofill;

use OCA\Tripbook\Autofill\CategoryMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CategoryMapperTest extends TestCase {
	/** @return iterable<string, array{string, string}> */
	public static function mappedIds(): iterable {
		yield 'hotel' => ['Q27686', 'hotel'];
		yield 'hiking trail' => ['Q2143825', 'route'];
		yield 'trail' => ['Q628179', 'route'];
		yield 'tourist attraction' => ['Q570116', 'place'];
		yield 'monastery' => ['Q44613', 'place'];
		yield 'castle' => ['Q23413', 'place'];
		yield 'park' => ['Q22698', 'place'];
		yield 'waterfall' => ['Q34038', 'place'];
		yield 'village' => ['Q532', 'place'];
		yield 'city' => ['Q515', 'place'];
	}

	#[DataProvider('mappedIds')]
	public function testCategoryMapping(string $wikidataId, string $category): void {
		$this->assertSame($category, (new CategoryMapper())->map([$wikidataId]));
	}

	public function testUnknownOrMissingTypesAreGeneral(): void {
		$mapper = new CategoryMapper();

		$this->assertSame('general', $mapper->map(['Q41176']));
		$this->assertSame('general', $mapper->map([]));
	}

	public function testFirstKnownTypeWins(): void {
		$this->assertSame('hotel', (new CategoryMapper())->map(['Q41176', 'Q27686', 'Q570116']));
	}
}
