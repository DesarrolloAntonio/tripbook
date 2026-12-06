<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Service\SearchText;
use PHPUnit\Framework\TestCase;

final class SearchTextTest extends TestCase {
	public function testFoldingDropsCaseAndAccents(): void {
		$this->assertSame('avila', SearchText::fold('Ávila'));
		$this->assertSame('avila', SearchText::fold("A\u{301}VILA"), 'an accent typed as its own character');
		$this->assertSame('espana 東京', SearchText::fold('España 東京'));
	}

	public function testMentionsIgnoresCaseAndAccentsOnBothSides(): void {
		$this->assertTrue(SearchText::mentions('Sierra de Ávila', 'ávila'));
		$this->assertTrue(SearchText::mentions('Sierra de Avila', 'ÁVILA'));
		$this->assertFalse(SearchText::mentions('Sierra de Gredos', 'avila'));
		$this->assertFalse(SearchText::mentions(null, 'avila'));
	}

	public function testNamesSortAsAPersonReadsThemAndEqualOnesKeepTheirOrder(): void {
		$names = ['Zaragoza', 'avila', 'Écija', 'Ávila', 'burgos'];

		$this->assertSame(['avila', 'Ávila', 'burgos', 'Écija', 'Zaragoza'], SearchText::sortedByName($names, strval(...)));
		$this->assertSame(['Zaragoza', 'Écija', 'burgos', 'avila', 'Ávila'], SearchText::sortedByName($names, strval(...), true));
	}
}
