<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Autofill;

use OCA\Tripbook\Autofill\LanguageCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LanguageCodeTest extends TestCase {
	/** @return array<string, array{string, ?string}> */
	public static function locales(): array {
		return [
			'language only' => ['de', 'de'],
			'Nextcloud locale' => ['de_DE', 'de'],
			'upper case' => ['PT_BR', 'pt'],
			'BCP 47 tag' => ['en-GB', 'en'],
			'script variant' => ['sr@latin', 'sr'],
			'three letters' => ['ast', 'ast'],
			'empty' => ['', null],
			'trailing newline' => ["de\n", null],
			'not a language' => ['evil.example.org/#', null],
			'too long' => ['german', null],
		];
	}

	#[DataProvider('locales')]
	public function testPrimaryLanguage(string $locale, ?string $expected): void {
		$this->assertSame($expected, LanguageCode::primary($locale));
	}
}
