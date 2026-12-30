<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Http;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\Http\FileDownloader;
use OCA\Tripbook\Http\ImmichClient;
use OCA\Tripbook\Http\JsonFetcher;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

final class ImmichClientTest extends TestCase {
	private function makeClient(
		string $immichUrl,
		string $publicUrl = '',
		?JsonFetcher $fetcher = null,
		?FileDownloader $downloader = null,
	): ImmichClient {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => match ([$app, $key]) {
				[Application::APP_ID, ConfigLexicon::IMMICH_URL] => $immichUrl,
				[Application::APP_ID, ConfigLexicon::IMMICH_PUBLIC_URL] => $publicUrl,
				default => $default,
			},
		);
		return new ImmichClient(
			$fetcher ?? $this->createMock(JsonFetcher::class),
			$downloader ?? new FileDownloader($this->createMock(IClientService::class), $this->createMock(IAppManager::class)),
			$config,
		);
	}

	public function testNormalizesBaseAndPublicUrlsWithOrWithoutApiSuffix(): void {
		$fetcher = $this->createMock(JsonFetcher::class);
		$fetcher->expects($this->once())
			->method('getFromConfiguredService')
			->with('http://192.168.1.50:2283/api/albums', ['x-api-key' => 'secret', 'Accept' => 'application/json'], [200], false)
			->willReturn([
				['id' => 'a1', 'albumName' => 'Old Trip', 'assetCount' => 12, 'startDate' => '2025-05-01T10:00:00.000Z', 'endDate' => '2025-05-04T18:00:00.000Z', 'albumThumbnailAssetId' => 't1'],
				['id' => 'a2', 'albumName' => 'New Trip', 'assetCount' => 40, 'startDate' => '2026-08-12T08:00:00.000Z', 'endDate' => '2026-08-20T22:00:00.000Z', 'albumThumbnailAssetId' => null],
			]);

		$client = $this->makeClient('http://192.168.1.50:2283/api/', 'https://photos.example.org/api/', $fetcher);
		$this->assertTrue($client->isConfigured());
		$this->assertSame('https://photos.example.org', $client->publicUrl());

		$albums = $client->listAlbums('secret');
		$this->assertSame(['a2', 'a1'], array_column($albums ?? [], 'id'));
		$this->assertSame('2026-08-12', $albums[0]['startDate']);
		$this->assertSame(40, $albums[0]['assetCount']);
	}

	public function testValidateKeyFallsBackToAlbumsWhenUsersMeIsNotPermitted(): void {
		$fetcher = $this->createMock(JsonFetcher::class);
		$fetcher->expects($this->exactly(2))
			->method('getFromConfiguredService')
			->willReturnMap([
				['http://nas:2283/api/users/me', ['x-api-key' => 'k', 'Accept' => 'application/json'], [200], false, null],
				['http://nas:2283/api/albums', ['x-api-key' => 'k', 'Accept' => 'application/json'], [200], false, []],
			]);

		$client = $this->makeClient('http://nas:2283', '', $fetcher);
		$this->assertTrue($client->validateKey('k'));
	}

	public function testGetAlbumKeepsOnlyImagesAndNormalizesTimestampsAndCoordinates(): void {
		$fetcher = $this->createMock(JsonFetcher::class);
		$fetcher->method('getWithStatusFromConfiguredService')->willReturn([
			'status' => 200,
			'data' => [
				'albumName' => 'Iceland 2026',
				'assets' => [
					[
						'id' => 'img-1',
						'type' => 'IMAGE',
						'checksum' => '2jmj7l5rSw0yVb/vlWAYkK/YBwk=',
						'exifInfo' => [
							'dateTimeOriginal' => '2026-08-12T14:35:22+02:00',
							'latitude' => 64.3104,
							'longitude' => -20.3024,
						],
					],
					[
						'id' => 'img-2',
						'type' => 'IMAGE',
						'exifInfo' => [
							'dateTimeOriginal' => '2026-08-12T10:00:00.000Z',
							'timeZone' => 'Europe/Madrid',
							'latitude' => 40.4168,
							'longitude' => null,
						],
					],
					[
						'id' => 'vid-1',
						'type' => 'VIDEO',
						'exifInfo' => ['dateTimeOriginal' => '2026-08-12T15:00:00Z'],
					],
				],
			],
		]);

		$client = $this->makeClient('http://nas:2283', '', $fetcher);
		$album = $client->getAlbum('k', 'album-1');

		$this->assertNotNull($album);
		$this->assertSame('Iceland 2026', $album['name']);
		$this->assertSame([
			['id' => 'img-1', 'takenAt' => '2026-08-12T14:35:22', 'latitude' => 64.3104, 'longitude' => -20.3024, 'checksum' => '2jmj7l5rSw0yVb/vlWAYkK/YBwk='],
			['id' => 'img-2', 'takenAt' => '2026-08-12T12:00:00', 'latitude' => null, 'longitude' => null],
		], $album['assets']);
	}

	public function testGetAlbumDistinguishes404FromNetworkAndServerErrors(): void {
		$fetcher = $this->createMock(JsonFetcher::class);
		$fetcher->expects($this->exactly(4))
			->method('getWithStatusFromConfiguredService')
			->willReturnOnConsecutiveCalls(
				['status' => 404, 'data' => ['message' => 'Not found']],
				['status' => 400, 'data' => ['message' => 'Not found or no album.read access']],
				null,
				['status' => 502, 'data' => null],
			);

		$client = $this->makeClient('http://nas:2283', '', $fetcher);
		$this->assertNull($client->getAlbum('k', 'missing-album'));
		$this->assertNull($client->getAlbum('k', 'missing-album-v4'));

		try {
			$client->getAlbum('k', 'unreachable-album');
			$this->fail('Expected UpstreamFailed on transport error');
		} catch (UpstreamFailed) {
			$this->addToAssertionCount(1);
		}

		try {
			$client->getAlbum('k', 'server-error-album');
			$this->fail('Expected UpstreamFailed on 502');
		} catch (UpstreamFailed) {
			$this->addToAssertionCount(1);
		}
	}

	public function testGetAlbumFallsBackToMetadataSearchOnImmichV3(): void {
		$fetcher = $this->createMock(JsonFetcher::class);
		$fetcher->expects($this->once())
			->method('getWithStatusFromConfiguredService')
			->with('http://nas:2283/api/albums/album-v3', ['x-api-key' => 'k', 'Accept' => 'application/json'], false)
			->willReturn([
				'status' => 200,
				'data' => [
					'id' => 'album-v3',
					'albumName' => 'Japan 2026',
					'assetCount' => 2,
				],
			]);
		$fetcher->expects($this->once())
			->method('postToConfiguredService')
			->with(
				'http://nas:2283/api/search/metadata',
				[
					'type' => 'IMAGE',
					'withExif' => true,
					'albumIds' => ['album-v3'],
					'page' => 1,
					'size' => 250,
				],
				['x-api-key' => 'k', 'Accept' => 'application/json'],
			)
			->willReturn([
				'assets' => [
					'nextPage' => null,
					'items' => [
						['id' => 'img-a', 'type' => 'IMAGE', 'exifInfo' => ['dateTimeOriginal' => '2026-04-02T10:15:00+09:00', 'latitude' => 35.6762, 'longitude' => 139.6503]],
					],
				],
			]);

		$client = $this->makeClient('http://nas:2283', '', $fetcher);
		$album = $client->getAlbum('k', 'album-v3');

		$this->assertNotNull($album);
		$this->assertSame('Japan 2026', $album['name']);
		$this->assertSame([
			['id' => 'img-a', 'takenAt' => '2026-04-02T10:15:00', 'latitude' => 35.6762, 'longitude' => 139.6503],
		], $album['assets']);
	}

	public function testSearchAssetsFailsEntireSearchWhenSecondPageFails(): void {
		$page1Items = [];
		for ($i = 0; $i < 250; $i++) {
			$page1Items[] = ['id' => 'img-' . $i, 'type' => 'IMAGE', 'exifInfo' => []];
		}
		$fetcher = $this->createMock(JsonFetcher::class);
		$fetcher->expects($this->exactly(2))
			->method('postToConfiguredService')
			->willReturnOnConsecutiveCalls(
				['assets' => ['nextPage' => '2', 'items' => $page1Items]],
				null,
			);

		$client = $this->makeClient('http://nas:2283', '', $fetcher);
		$this->assertNull($client->searchAssetsByDate('k', '2026-08-01', '2026-08-10'));
	}

	public function testAddAssetsToAlbumReturnsOnlyConfirmedOrDuplicateAssetIds(): void {
		$fetcher = $this->createMock(JsonFetcher::class);
		$fetcher->expects($this->once())
			->method('sendToConfiguredService')
			->with(
				'PUT',
				'http://nas:2283/api/albums/alb-1/assets',
				['ids' => ['a1', 'a2', 'a3']],
				['x-api-key' => 'k', 'Accept' => 'application/json'],
			)
			->willReturn([
				'status' => 200,
				'data' => [
					['id' => 'a1', 'success' => true],
					['id' => 'a2', 'success' => false, 'error' => 'duplicate'],
					['id' => 'a3', 'success' => false, 'error' => 'not_found'],
				],
			]);

		$client = $this->makeClient('http://nas:2283', '', $fetcher);
		$this->assertSame(['a1', 'a2'], $client->addAssetsToAlbum('k', 'alb-1', ['a1', 'a2', 'a3']));
	}

	public function testSearchAssetsByDateUsesPostMetadataSearch(): void {
		$fetcher = $this->createMock(JsonFetcher::class);
		$fetcher->expects($this->once())
			->method('postToConfiguredService')
			->with(
				'http://nas:2283/api/search/metadata',
				[
					'type' => 'IMAGE',
					'withExif' => true,
					'takenAfter' => '2026-08-10T00:00:00.000Z',
					'takenBefore' => '2026-08-15T23:59:59.999Z',
					'page' => 1,
					'size' => 250,
				],
				['x-api-key' => 'k', 'Accept' => 'application/json'],
			)
			->willReturn([
				'assets' => [
					'nextPage' => null,
					'items' => [
						['id' => 'img-1', 'type' => 'IMAGE', 'exifInfo' => ['dateTimeOriginal' => '2026-08-11T09:00:00+00:00', 'latitude' => 41.0, 'longitude' => -4.0]],
					],
				],
			]);

		$client = $this->makeClient('http://nas:2283', '', $fetcher);
		$assets = $client->searchAssetsByDate('k', '2026-08-10', '2026-08-15');
		$this->assertSame([['id' => 'img-1', 'takenAt' => '2026-08-11T09:00:00', 'latitude' => 41.0, 'longitude' => -4.0]], $assets);
	}

	public function testServerVersionFormatsMajorMinorPatchAndRejectsMalformed(): void {
		$fetcher = $this->createMock(JsonFetcher::class);
		$fetcher->expects($this->exactly(2))
			->method('getFromConfiguredService')
			->with('http://nas:2283/api/server/version', ['x-api-key' => 'k', 'Accept' => 'application/json'], [200], false)
			->willReturnOnConsecutiveCalls(
				['major' => 3, 'minor' => 4, 'patch' => 2],
				['major' => 'bad'],
			);

		$client = $this->makeClient('http://nas:2283', '', $fetcher);
		$this->assertSame('3.4.2', $client->serverVersion('k'));
		$this->assertNull($client->serverVersion('k'));
	}

	public function testParseDiscardsUploadTimestampFallbackAndUsesFilenameWhenAvailable(): void {
		$fetcher = $this->createMock(JsonFetcher::class);
		$fetcher->method('getWithStatusFromConfiguredService')->willReturn([
			'status' => 200,
			'data' => [
				'albumName' => 'Mixed',
				'assets' => [
					[
						'id' => 'no-exif-no-name',
						'type' => 'IMAGE',
						'localDateTime' => '2026-11-16T00:43:50.000Z',
						'fileCreatedAt' => '2026-11-16T00:43:50.000Z',
						'originalFileName' => 'IMG_9984.HEIC',
						'exifInfo' => [],
					],
					[
						'id' => 'no-exif-with-pxl-name',
						'type' => 'IMAGE',
						'localDateTime' => '2026-11-16T00:43:50.000Z',
						'fileCreatedAt' => '2026-11-16T00:43:50.000Z',
						'originalFileName' => 'PXL_20261010_082457985.jpg',
						'exifInfo' => [],
					],
				],
			],
		]);

		$client = $this->makeClient('http://nas:2283', '', $fetcher);
		$album = $client->getAlbum('k', 'album-mixed');

		$this->assertNotNull($album);
		$this->assertSame([
			['id' => 'no-exif-no-name', 'takenAt' => null, 'latitude' => null, 'longitude' => null],
			['id' => 'no-exif-with-pxl-name', 'takenAt' => '2026-10-10T08:24:57', 'latitude' => null, 'longitude' => null],
		], $album['assets']);
	}
}
