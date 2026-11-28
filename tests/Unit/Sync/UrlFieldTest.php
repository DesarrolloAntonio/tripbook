<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Sync;

use OCA\Tripbook\Sync\Validator\UrlField;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UrlFieldTest extends TestCase {
	/** @return iterable<string, array{string, bool}> */
	public static function urlsOnWikimedia(): iterable {
		yield 'https' => ['https://upload.wikimedia.org/a.jpg', true];
		yield 'scheme in capitals' => ['HTTPS://upload.wikimedia.org/a.jpg', true];
		yield 'host in capitals' => ['https://UPLOAD.Wikimedia.org/a.jpg', true];
		yield 'http' => ['http://upload.wikimedia.org/a.jpg', false];
		yield 'other host' => ['https://upload.wikimedia.org.example.org/a.jpg', false];
		yield 'no scheme' => ['//upload.wikimedia.org/a.jpg', false];
	}

	#[DataProvider('urlsOnWikimedia')]
	public function testIsHttpsOn(string $url, bool $expected): void {
		$this->assertSame($expected, UrlField::isHttpsOn($url, 'upload.wikimedia.org'));
	}

	public function testSchemeIsLowerCase(): void {
		$this->assertSame('https', UrlField::scheme('HTTPS://example.org'));
		$this->assertSame('', UrlField::scheme('example.org/a'));
	}
}
