<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Service\PhotoFacts;
use OCP\Files\File;
use OCP\FilesMetadata\Exceptions\FilesMetadataNotFoundException;
use OCP\FilesMetadata\IFilesMetadataManager;
use OCP\FilesMetadata\Model\IFilesMetadata;
use PHPUnit\Framework\TestCase;

final class PhotoFactsTest extends TestCase {
	private const string FIXTURES = __DIR__ . '/../../fixtures/trip/';

	/** @param array<string, mixed> $metadata Nextcloud's metadata of the file: key => value */
	private function facts(?string $fixture, array $metadata = [], int $mtime = 0): array {
		$stored = $this->createMock(IFilesMetadata::class);
		$stored->method('hasKey')->willReturnCallback(static fn (string $key): bool => array_key_exists($key, $metadata));
		$stored->method('getInt')->willReturnCallback(static fn (string $key): int => (int)$metadata[$key]);
		$stored->method('getArray')->willReturnCallback(static fn (string $key): array => (array)$metadata[$key]);
		$manager = $this->createMock(IFilesMetadataManager::class);
		$manager->method('getMetadataForNode')->willReturn($stored);

		$file = $this->createMock(File::class);
		$file->method('fopen')->willReturnCallback(static function () use ($fixture) {
			if ($fixture === null) {
				$stream = fopen('php://memory', 'r+');
				fwrite($stream, 'not an image');
				rewind($stream);
				return $stream;
			}
			return fopen(self::FIXTURES . $fixture, 'r');
		});
		$file->method('getMTime')->willReturn($mtime);

		return (new PhotoFacts($manager))->of($file);
	}

	public function testReadsTheCameraTimeAndPositionFromTheExifData(): void {
		$facts = $this->facts('day1-geotagged.jpg');

		$this->assertSame('2026-08-12T23:59:00', $facts['takenAt']);
		$this->assertEqualsWithDelta(64.1355, $facts['latitude'], 0.0001);
		$this->assertEqualsWithDelta(-21.8954, $facts['longitude'], 0.0001);
	}

	public function testReadsAPhotoInTheHeifContainerPhonesWrite(): void {
		$facts = $this->facts('day3-geotagged.heic');

		$this->assertSame('2026-08-14T09:15:00', $facts['takenAt']);
		$this->assertEqualsWithDelta(64.3271, $facts['latitude'], 0.0001);
		$this->assertEqualsWithDelta(-20.1199, $facts['longitude'], 0.0001);
	}

	public function testAFileNextcloudHasNoMetadataForIsReadDirectly(): void {
		$manager = $this->createMock(IFilesMetadataManager::class);
		$manager->method('getMetadataForNode')->willThrowException(new FilesMetadataNotFoundException());
		$file = $this->createMock(File::class);
		$file->method('fopen')->willReturnCallback(static fn () => fopen(self::FIXTURES . 'day2-geotagged.jpg', 'r'));

		$facts = (new PhotoFacts($manager))->of($file);

		$this->assertSame('2026-08-13T00:01:00', $facts['takenAt']);
		$this->assertEqualsWithDelta(63.5321, $facts['latitude'], 0.0001);
	}

	public function testAPhotoWithoutPositionKeepsItsTime(): void {
		$this->assertSame(['takenAt' => '2026-08-13T12:30:00', 'latitude' => null, 'longitude' => null], $this->facts('day2-no-position.jpg'));
	}

	public function testNextcloudMetadataComesFirst(): void {
		$facts = $this->facts('day1-geotagged.jpg', [
			'photos-original_date_time' => gmmktime(10, 0, 0, 8, 1, 2026),
			'photos-gps' => ['latitude' => 40.4168, 'longitude' => -3.7038, 'altitude' => 650],
		]);

		$this->assertSame(['takenAt' => '2026-08-01T10:00:00', 'latitude' => 40.4168, 'longitude' => -3.7038], $facts);
	}

	public function testWithoutACameraDateThePhotoStaysUndated(): void {
		$mtime = gmmktime(18, 45, 0, 7, 30, 2026);

		$this->assertSame(
			['takenAt' => null, 'latitude' => null, 'longitude' => null],
			$this->facts(null, [], $mtime),
		);
		$this->assertSame(
			['takenAt' => null, 'latitude' => null, 'longitude' => null],
			$this->facts(null, ['photos-original_date_time' => $mtime], $mtime),
			'Nextcloud metadata equal to file mtime on an EXIF-less photo is not a capture time',
		);
	}

	public function testImpossiblePositionsAreDropped(): void {
		foreach ([['latitude' => 0.0, 'longitude' => 0.0], ['latitude' => 95.0, 'longitude' => 10.0], ['latitude' => 10.0, 'longitude' => 181.0]] as $gps) {
			$facts = $this->facts(null, ['photos-gps' => $gps], 1);
			$this->assertNull($facts['latitude']);
			$this->assertNull($facts['longitude']);
		}
	}
}
