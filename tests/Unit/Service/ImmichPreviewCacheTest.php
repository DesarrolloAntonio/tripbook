<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Http\ImmichClient;
use OCA\Tripbook\Service\ImmichCredentials;
use OCA\Tripbook\Service\ImmichPreviewCache;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use PHPUnit\Framework\TestCase;

final class ImmichPreviewCacheTest extends TestCase {
	public function testFetchesAndCachesThumbnailOnMissAndServesFromCacheOnHit(): void {
		$storedFile = $this->createMock(ISimpleFile::class);
		$userFolder = $this->createMock(ISimpleFolder::class);
		$exists = false;
		$userFolder->method('fileExists')->willReturnCallback(static function (string $name) use (&$exists): bool {
			return $exists && $name === 'asset-1-thumbnail.jpg';
		});
		$userFolder->expects($this->once())
			->method('newFile')
			->with('asset-1-thumbnail.jpg', 'jpeg-bytes')
			->willReturnCallback(static function () use (&$exists, $storedFile): ISimpleFile {
				$exists = true;
				return $storedFile;
			});
		$userFolder->expects($this->once())
			->method('getFile')
			->with('asset-1-thumbnail.jpg')
			->willReturn($storedFile);

		$rootFolder = $this->createMock(ISimpleFolder::class);
		$rootFolder->method('getOrCreateFolder')->with(hash('sha256', 'alice'))->willReturn($userFolder);

		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->with('immich-previews')->willReturn($rootFolder);

		$factory = $this->createMock(IAppDataFactory::class);
		$factory->method('get')->with(Application::APP_ID)->willReturn($appData);

		$stream = fopen('php://temp', 'rb+');
		$this->assertIsResource($stream);
		fwrite($stream, 'jpeg-bytes');
		rewind($stream);

		$immich = $this->createMock(ImmichClient::class);
		$immich->method('isConfigured')->willReturn(true);
		$immich->expects($this->once())
			->method('downloadThumbnail')
			->with('secret', 'asset-1', ImmichClient::SIZE_THUMBNAIL)
			->willReturn(['stream' => $stream, 'mime' => 'image/jpeg']);

		$creds = $this->createMock(ImmichCredentials::class);
		$creds->method('getKey')->with('alice')->willReturn('secret');

		$cache = new ImmichPreviewCache($factory, $immich, $creds);

		// First call fetches from Immich and writes cache.
		$this->assertSame($storedFile, $cache->getOrFetch('alice', 'asset-1', 256, 256));
		// Second call hits AppData cache without calling Immich again.
		$this->assertSame($storedFile, $cache->getOrFetch('alice', 'asset-1', 256, 256));
	}

	public function testThrowsNotFoundWhenUserHasNoApiKey(): void {
		$userFolder = $this->createMock(ISimpleFolder::class);
		$userFolder->method('fileExists')->willReturn(false);
		$rootFolder = $this->createMock(ISimpleFolder::class);
		$rootFolder->method('getOrCreateFolder')->willReturn($userFolder);
		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->willReturn($rootFolder);
		$factory = $this->createMock(IAppDataFactory::class);
		$factory->method('get')->willReturn($appData);

		$immich = $this->createMock(ImmichClient::class);
		$creds = $this->createMock(ImmichCredentials::class);
		$creds->method('getKey')->willReturn(null);

		$cache = new ImmichPreviewCache($factory, $immich, $creds);

		$this->expectException(NotFound::class);
		$cache->getOrFetch('alice', 'asset-1', 800, 600);
	}

	public function testPurgeOlderThanDeletesOnlyExpiredEntries(): void {
		$old = $this->createMock(ISimpleFile::class);
		$old->method('getMTime')->willReturn(100);
		$old->expects($this->once())->method('delete');

		$fresh = $this->createMock(ISimpleFile::class);
		$fresh->method('getMTime')->willReturn(500);
		$fresh->expects($this->never())->method('delete');

		$userFolder = $this->createMock(ISimpleFolder::class);
		$userFolder->method('getDirectoryListing')->willReturn([$old, $fresh]);
		$rootFolder = $this->createMock(ISimpleFolder::class);
		$rootFolder->method('getDirectoryListing')->willReturn([$userFolder]);
		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->with('immich-previews')->willReturn($rootFolder);
		$factory = $this->createMock(IAppDataFactory::class);
		$factory->method('get')->willReturn($appData);

		$cache = new ImmichPreviewCache(
			$factory,
			$this->createMock(ImmichClient::class),
			$this->createMock(ImmichCredentials::class),
		);
		$cache->purgeOlderThan(300);
	}
}
