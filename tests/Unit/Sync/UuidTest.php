<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Tests\Unit\Sync;

use OCA\Viajes\Sync\Uuid;
use PHPUnit\Framework\TestCase;

final class UuidTest extends TestCase {
	public function testAcceptsLowercaseV7(): void {
		$this->assertTrue(Uuid::isV7('01890a5d-ac96-774b-bcce-b302099a8057'));
		$this->assertTrue(Uuid::isV7('01890a5d-ac96-7000-8000-000000000000'));
		$this->assertTrue(Uuid::isV7('01890a5d-ac96-7fff-bfff-ffffffffffff'));
	}

	public function testRejectsOtherForms(): void {
		foreach ([
			'01890A5D-AC96-774B-BCCE-B302099A8057', // uppercase
			'01890a5d-ac96-474b-bcce-b302099a8057', // v4
			'01890a5d-ac96-774b-ccce-b302099a8057', // wrong variant
			'01890a5d-ac96-774b-7cce-b302099a8057', // wrong variant
			'01890a5dac96774bbcceb302099a8057', // no hyphens
			'{01890a5d-ac96-774b-bcce-b302099a8057}',
			'01890a5d-ac96-774b-bcce-b302099a8057 ',
			"01890a5d-ac96-774b-bcce-b302099a8057\n",
			'',
			'not-a-uuid',
		] as $bad) {
			$this->assertFalse(Uuid::isV7($bad), var_export($bad, true));
		}
	}
}
