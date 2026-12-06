<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Service\Distance;
use PHPUnit\Framework\TestCase;

final class DistanceTest extends TestCase {
	public function testADegreeOfLatitudeIsAbout111Kilometres(): void {
		$this->assertEqualsWithDelta(111_195, Distance::metres(40.0, -3.0, 41.0, -3.0), 1);
	}

	public function testADegreeOfLongitudeShrinksAwayFromTheEquator(): void {
		$this->assertEqualsWithDelta(111_195, Distance::metres(0.0, 10.0, 0.0, 11.0), 1);
		$this->assertEqualsWithDelta(55_597, Distance::metres(60.0, 10.0, 60.0, 11.0), 10);
	}

	public function testAPointIsNoDistanceFromItself(): void {
		$this->assertSame(0.0, Distance::metres(64.1, -21.9, 64.1, -21.9));
	}
}
