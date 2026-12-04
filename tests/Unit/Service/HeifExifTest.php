<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Service\HeifExif;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HeifExifTest extends TestCase {
	private const string FIXTURES = __DIR__ . '/../../fixtures/trip/';

	/** @return resource */
	private static function stream(string $bytes) {
		$stream = fopen('php://memory', 'r+b');
		self::assertIsResource($stream);
		fwrite($stream, $bytes);
		rewind($stream);
		return $stream;
	}

	public function testFindsTheTiffBlockOfTheExifItem(): void {
		$tiff = HeifExif::tiff(self::stream((string)file_get_contents(self::FIXTURES . 'day3-geotagged.heic')));

		$this->assertNotNull($tiff);
		// A TIFF header: byte order, then 42.
		$this->assertContains(substr($tiff, 0, 4), ["MM\x00\x2a", "II\x2a\x00"]);
	}

	/** @return array<string, array{string}> */
	public static function filesWithoutAnExifItem(): array {
		$heic = (string)file_get_contents(self::FIXTURES . 'day3-geotagged.heic');
		return [
			'a JPEG' => [(string)file_get_contents(self::FIXTURES . 'day1-geotagged.jpg')],
			'an empty file' => [''],
			'a HEIF cut in the middle of its boxes' => [substr($heic, 0, 120)],
			'a box that claims to be larger than the file' => ["\x00\x00\x00\x18ftypheic\x00\x00\x00\x00heic" . "\x7f\xff\xff\xffmeta\x00\x00\x00\x00"],
			'a box of size zero in a loop' => ["\x00\x00\x00\x18ftypheic\x00\x00\x00\x00heic" . str_repeat("\x00\x00\x00\x00free", 4)],
		];
	}

	#[DataProvider('filesWithoutAnExifItem')]
	public function testAFileWithoutAReadableExifItemGivesNothing(string $bytes): void {
		$this->assertNull(HeifExif::tiff(self::stream($bytes)));
	}
}
