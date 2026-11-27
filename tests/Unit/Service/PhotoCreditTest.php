<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Service\PhotoCredit;
use OCA\Tripbook\Sync\Validator\PhotoValidator;
use PHPUnit\Framework\TestCase;

final class PhotoCreditTest extends TestCase {
	public function testCreditsAuthorAndLicense(): void {
		$this->assertSame('Jane Doe, CC BY-SA 4.0', PhotoCredit::attribution('Jane Doe', 'CC BY-SA 4.0'));
	}

	public function testLicenseAloneWithoutAuthor(): void {
		$this->assertSame('CC0', PhotoCredit::attribution("  \n ", 'CC0'));
	}

	public function testCollapsesWhitespaceInTheAuthor(): void {
		$this->assertSame('Jane Doe of Paris, CC0', PhotoCredit::attribution("Jane\n\tDoe   of Paris", 'CC0'));
	}

	public function testCutsALongAuthorSoThatTheLicenseSurvives(): void {
		$attribution = PhotoCredit::attribution(str_repeat('é', 600), 'CC BY-SA 2.0');

		$this->assertSame(PhotoValidator::MAX_ATTRIBUTION_LENGTH, mb_strlen($attribution));
		$this->assertStringEndsWith('é…, CC BY-SA 2.0', $attribution);
	}
}
