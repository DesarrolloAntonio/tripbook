<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Service;

use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Exception\ImmichForbidden;
use OCA\Tripbook\Http\ImmichClient;
use OCA\Tripbook\Service\ImmichCredentials;
use OCA\Tripbook\Service\PhotoFacts;
use OCA\Tripbook\Service\PhotoFiles;
use OCA\Tripbook\Service\StopNameQueue;
use OCA\Tripbook\Service\TripImmichSync;
use OCA\Tripbook\Service\TripPhotoImporter;
use OCA\Tripbook\Service\TripStops;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\RowStamper;
use OCA\Tripbook\Sync\TripFollowsPhotos;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\VersionClock;
use OCP\Files\IRootFolder;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\Server;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class TripImmichSyncTest extends TestCase {
	private const string PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
	private const array TABLES = ['tripbook_trip_photos', 'tripbook_stops', 'tripbook_trips', 'tripbook_users'];

	private IDBConnection $connection;
	private ImmichCredentials $credentials;
	private string $userId;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->credentials = Server::get(ImmichCredentials::class);
		$this->userId = 'immich-sync-' . bin2hex(random_bytes(5));
		Server::get(IUserManager::class)->createUser($this->userId, 'Pw-' . bin2hex(random_bytes(8)));
		$this->credentials->setKey($this->userId, 'test-immich-key');
	}

	protected function tearDown(): void {
		$this->credentials->deleteKey($this->userId);
		foreach (self::TABLES as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($this->userId)))
				->executeStatement();
		}
		Server::get(IUserManager::class)->get($this->userId)?->delete();
	}

	private function createTrip(string $name): string {
		$id = Uuid::v7();
		Server::get(EntityWriter::class)->apply($this->userId, new Mutation(EntityType::Trip->value, $id, Mutation::UPSERT, null, ['name' => $name]));
		return $id;
	}

	private function addLocalPhoto(string $tripId, string $name, ?string $extraBytes = null): TripPhoto {
		$bytes = base64_decode(self::PNG_BASE64, true);
		$this->assertIsString($bytes);
		if ($extraBytes !== null) {
			$bytes .= $extraBytes;
		}
		$folder = Server::get(IRootFolder::class)->getUserFolder($this->userId);
		$file = $folder->newFile($name, $bytes);
		Server::get(TripPhotoImporter::class)->importFiles($this->userId, $tripId, [$file->getId()]);
		$photos = Server::get(TripPhotoRepository::class)->findLiveByTripAndFiles($this->userId, $tripId, [$file->getId()]);
		$this->assertArrayHasKey($file->getId(), $photos);
		return $photos[$file->getId()];
	}

	private static function pngBytes(string $extra = ''): string {
		$bytes = base64_decode(self::PNG_BASE64, true);
		self::assertIsString($bytes);
		return $bytes . $extra;
	}

	private static function immichChecksum(string $bytes): string {
		return base64_encode(sha1($bytes, true));
	}

	private function syncServiceWith(ImmichClient $immich): TripImmichSync {
		$importer = new TripPhotoImporter(
			$this->connection,
			Server::get(VersionClock::class),
			Server::get(RowStamper::class),
			Server::get(TripRepository::class),
			Server::get(TripPhotoRepository::class),
			Server::get(StopRepository::class),
			Server::get(IRootFolder::class),
			Server::get(PhotoFacts::class),
			Server::get(TripFollowsPhotos::class),
			Server::get(TripStops::class),
			$this->createMock(StopNameQueue::class),
			$immich,
			$this->credentials,
			Server::get(PhotoFiles::class),
		);
		return new TripImmichSync(
			$this->connection,
			Server::get(VersionClock::class),
			Server::get(RowStamper::class),
			Server::get(TripRepository::class),
			Server::get(TripPhotoRepository::class),
			Server::get(PhotoFiles::class),
			Server::get(TripFollowsPhotos::class),
			$importer,
			$immich,
			$this->credentials,
			new NullLogger(),
		);
	}

	public function testCreatesAlbumUploadsLocalPhotoLinksExternalIdAndNeverDuplicates(): void {
		$tripId = $this->createTrip('Kyoto');
		$this->addLocalPhoto($tripId, 'ramen.png');

		$immich = $this->createMock(ImmichClient::class);
		$immich->method('isConfigured')->willReturn(true);
		$immich->expects($this->once())
			->method('createAlbum')
			->with('test-immich-key', 'Kyoto Album')
			->willReturn(['id' => 'alb-kyoto-1', 'name' => 'Kyoto Album']);
		$immich->expects($this->once())
			->method('uploadAsset')
			->willReturn(['id' => 'asset-ramen-1', 'duplicate' => false]);
		$immich->expects($this->once())
			->method('addAssetsToAlbum')
			->with('test-immich-key', 'alb-kyoto-1', ['asset-ramen-1'])
			->willReturn(['asset-ramen-1']);
		$immich->expects($this->once())
			->method('getAlbum')
			->with('test-immich-key', 'alb-kyoto-1')
			->willReturn([
				'name' => 'Kyoto Album',
				'assets' => [
					['id' => 'asset-ramen-1', 'takenAt' => '2026-04-02T12:30:00', 'latitude' => 35.01, 'longitude' => 135.76],
					['id' => 'asset-temple-2', 'takenAt' => '2026-04-02T15:00:00', 'latitude' => 35.02, 'longitude' => 135.77],
				],
			]);

		$service = $this->syncServiceWith($immich);
		$created = $service->sync($this->userId, $tripId, null, 'Kyoto Album');
		$this->assertSame('alb-kyoto-1', $created['albumId']);
		$this->assertSame(1, $created['pushed']);
		$this->assertFalse($created['readOnly']);
		$this->assertFalse($created['hasMore']);
		$this->assertEquals(['kind' => 'immich', 'ref' => 'alb-kyoto-1'], $created['trip']['source']);

		// The local TripPhoto row now also carries externalSource/externalId.
		$photosAfterCreate = Server::get(TripPhotoRepository::class)->findLiveByTrip($this->userId, $tripId);
		$this->assertCount(1, $photosAfterCreate);
		$this->assertNotNull($photosAfterCreate[0]->fileId);
		$this->assertSame(TripPhoto::EXTERNAL_IMMICH, $photosAfterCreate[0]->externalSource);
		$this->assertSame('asset-ramen-1', $photosAfterCreate[0]->externalId);

		// A subsequent sync pulls ONLY the new temple photo (reading the album once) and does NOT duplicate ramen.png!
		$second = $service->sync($this->userId, $tripId);
		$this->assertSame(1, $second['pulled']);
		$this->assertSame(0, $second['pushed']);
		$this->assertFalse($second['hasMore']);
		$this->assertCount(2, Server::get(TripPhotoRepository::class)->findLiveByTrip($this->userId, $tripId));
	}

	public function testPhotoRemovedFromAlbumStaysVisibleInTripAndIsNotReAddedWhileNewPhotoIsPushed(): void {
		$tripId = $this->createTrip('Osaka');
		$this->addLocalPhoto($tripId, 'takoyaki.png');

		$albumAssets = [];
		$addedBatches = [];
		$uploadCount = 0;

		$immich = $this->createMock(ImmichClient::class);
		$immich->method('isConfigured')->willReturn(true);
		$immich->method('createAlbum')->willReturn(['id' => 'alb-osaka', 'name' => 'Osaka']);
		$immich->method('getAlbum')->willReturnCallback(static function () use (&$albumAssets): array {
			return ['name' => 'Osaka', 'assets' => $albumAssets];
		});
		$immich->method('uploadAsset')->willReturnCallback(static function () use (&$uploadCount): array {
			$uploadCount++;
			return ['id' => 'asset-' . $uploadCount, 'duplicate' => false];
		});
		$immich->method('addAssetsToAlbum')->willReturnCallback(static function (string $key, string $albumId, array $ids) use (&$addedBatches): array {
			$addedBatches[] = $ids;
			return $ids;
		});

		$service = $this->syncServiceWith($immich);

		// 1. Initial sync creates album and pushes asset-1.
		$first = $service->sync($this->userId, $tripId, null, 'Osaka');
		$this->assertSame(1, $first['pushed']);
		$this->assertSame([['asset-1']], $addedBatches);

		// 2. User removes asset-1 from the Immich album ($albumAssets is now empty), then syncs again.
		$albumAssets = [];
		$second = $service->sync($this->userId, $tripId);
		$this->assertSame(0, $second['pushed']);
		$this->assertCount(1, $addedBatches, 'addAssetsToAlbum must NOT be called for a photo removed from the album');
		$photos = Server::get(TripPhotoRepository::class)->findLiveByTrip($this->userId, $tripId);
		$this->assertCount(1, $photos);
		$this->assertFalse($photos[0]->hidden, 'photo removed from album stays visible in the trip');

		// 3. A brand-new photo added to the trip IS pushed, still without re-adding asset-1.
		$this->addLocalPhoto($tripId, 'castle.png');
		$third = $service->sync($this->userId, $tripId);
		$this->assertSame(1, $third['pushed']);
		$this->assertSame([['asset-1'], ['asset-2']], $addedBatches);

		// 4. A photo deleted from the trip does NOT reappear on subsequent syncs even when still in the album.
		$albumAssets = [
			['id' => 'asset-2', 'takenAt' => '2026-04-02T12:00:00', 'latitude' => 34.69, 'longitude' => 135.50],
		];
		$livePhotos = Server::get(TripPhotoRepository::class)->findLiveByTrip($this->userId, $tripId);
		$photo2 = array_values(array_filter($livePhotos, static fn (TripPhoto $p): bool => $p->externalId === 'asset-2'))[0];
		Server::get(EntityWriter::class)->apply($this->userId, new Mutation(EntityType::TripPhoto->value, $photo2->id, Mutation::DELETE, null, []));

		$fourth = $service->sync($this->userId, $tripId);
		$this->assertSame(0, $fourth['pulled']);
		$this->assertCount(1, Server::get(TripPhotoRepository::class)->findLiveByTrip($this->userId, $tripId));
	}

	public function testBatchingCapsUploadsPerRequestAndReturnsHasMoreWhilePersistingIncrementally(): void {
		$tripId = $this->createTrip('Big Trip');
		$total = TripImmichSync::MAX_UPLOADS_PER_REQUEST + 2;
		for ($i = 1; $i <= $total; $i++) {
			$this->addLocalPhoto($tripId, 'photo-' . $i . '.png');
		}

		$uploadCounter = 0;
		$immich = $this->createMock(ImmichClient::class);
		$immich->method('isConfigured')->willReturn(true);
		$immich->method('createAlbum')->willReturn(['id' => 'alb-big', 'name' => 'Big Trip']);
		$immich->method('getAlbum')->willReturn(['name' => 'Big Trip', 'assets' => []]);
		$immich->method('uploadAsset')->willReturnCallback(static function () use (&$uploadCounter): array {
			$uploadCounter++;
			return ['id' => 'asset-big-' . $uploadCounter, 'duplicate' => false];
		});
		$immich->method('addAssetsToAlbum')->willReturnCallback(static fn (string $k, string $a, array $ids): array => $ids);

		$service = $this->syncServiceWith($immich);

		$batch1 = $service->sync($this->userId, $tripId, null, 'Big Trip');
		$this->assertSame(TripImmichSync::MAX_UPLOADS_PER_REQUEST, $batch1['pushed']);
		$this->assertTrue($batch1['hasMore']);

		$batch2 = $service->sync($this->userId, $tripId);
		$this->assertSame(2, $batch2['pushed']);
		$this->assertFalse($batch2['hasMore']);
		$this->assertSame($total, $uploadCounter);
	}

	public function testReadOnlyKeyStillPullsFromExistingAlbumAndReportsReadOnly(): void {
		$tripId = $this->createTrip('Iceland');
		$this->addLocalPhoto($tripId, 'coffee.png');

		$immich = $this->createMock(ImmichClient::class);
		$immich->method('isConfigured')->willReturn(true);
		$immich->method('getAlbum')
			->with('test-immich-key', 'alb-ice-1')
			->willReturn([
				'name' => 'Iceland 2026',
				'assets' => [
					['id' => 'asset-ice-1', 'takenAt' => '2026-08-12T10:00:00', 'latitude' => 64.3, 'longitude' => -20.3],
				],
			]);
		$immich->method('uploadAsset')->willThrowException(new ImmichForbidden('read only'));
		$immich->method('createAlbum')->willThrowException(new ImmichForbidden('read only'));

		$service = $this->syncServiceWith($immich);

		// Creating a new album throws ImmichForbidden so the controller answers 403.
		try {
			$service->sync($this->userId, $tripId, null, 'New Album');
			$this->fail('Expected ImmichForbidden');
		} catch (ImmichForbidden) {
			$this->addToAssertionCount(1);
		}

		// Linking an existing album pulls new photos and signals readOnly=true cleanly.
		$res = $service->sync($this->userId, $tripId, 'alb-ice-1');
		$this->assertSame(1, $res['pulled']);
		$this->assertSame(0, $res['pushed']);
		$this->assertTrue($res['readOnly']);
		$this->assertEquals(['kind' => 'immich', 'ref' => 'alb-ice-1'], $res['trip']['source']);
	}

	public function testSyncLinksSingleLocalPhotoAlreadyInAlbumBySha1WithoutDuplicatingAndImportsAlbumOnlyPhoto(): void {
		$tripId = $this->createTrip('Lisbon');
		$localPhoto = $this->addLocalPhoto($tripId, 'tram.png', 'tram-bytes');
		$localChecksum = self::immichChecksum(self::pngBytes('tram-bytes'));
		$albumOnlyChecksum = self::immichChecksum(self::pngBytes('bridge-bytes'));

		$immich = $this->createMock(ImmichClient::class);
		$immich->method('isConfigured')->willReturn(true);
		$immich->method('getAlbum')
			->with('test-immich-key', 'alb-lisbon')
			->willReturn([
				'name' => 'Lisbon',
				'assets' => [
					['id' => 'asset-tram', 'takenAt' => '2026-06-10T10:00:00', 'latitude' => 38.71, 'longitude' => -9.14, 'checksum' => $localChecksum],
					['id' => 'asset-bridge', 'takenAt' => '2026-06-10T12:00:00', 'latitude' => 38.69, 'longitude' => -9.18, 'checksum' => $albumOnlyChecksum],
				],
			]);
		$immich->method('uploadAsset')->willReturn(['id' => 'asset-tram', 'duplicate' => true]);
		$immich->expects($this->never())->method('addAssetsToAlbum');

		$res = $this->syncServiceWith($immich)->sync($this->userId, $tripId, 'alb-lisbon');
		$this->assertSame(1, $res['pulled'], 'Only the album-only photo should be imported');
		$this->assertSame(0, $res['pushed']);

		$photos = Server::get(TripPhotoRepository::class)->findLiveByTrip($this->userId, $tripId);
		$this->assertCount(2, $photos, 'Must not create a duplicate row for the local photo already in the album');

		$byId = [];
		foreach ($photos as $p) {
			$byId[$p->id] = $p;
		}
		$this->assertSame('asset-tram', $byId[$localPhoto->id]->externalId);
		$this->assertNotNull($byId[$localPhoto->id]->fileId);
		$this->assertSame(TripPhotoImporter::albumSyncKey(TripPhotoImporter::SOURCE_IMMICH, 'alb-lisbon'), $byId[$localPhoto->id]->syncedAlbumKey);
	}

	public function testSyncLinksMoreThanTwentyLocalPhotosAlreadyInAlbumWithoutDuplicating(): void {
		$tripId = $this->createTrip('Big Dedup');
		$total = TripImmichSync::MAX_UPLOADS_PER_REQUEST + 5;
		$assets = [];
		$uploadIdx = 0;
		for ($i = 1; $i <= $total; $i++) {
			$extra = 'big-photo-' . $i;
			$this->addLocalPhoto($tripId, 'p-' . $i . '.png', $extra);
			$assets[] = [
				'id' => 'asset-big-' . $i,
				'takenAt' => '2026-07-01T10:00:00',
				'latitude' => null,
				'longitude' => null,
				'checksum' => self::immichChecksum(self::pngBytes($extra)),
			];
		}

		$immich = $this->createMock(ImmichClient::class);
		$immich->method('isConfigured')->willReturn(true);
		$immich->method('getAlbum')->willReturn(['name' => 'Big Dedup', 'assets' => $assets]);
		$immich->method('uploadAsset')->willReturnCallback(static function () use (&$uploadIdx): array {
			$uploadIdx++;
			return ['id' => 'asset-big-' . $uploadIdx, 'duplicate' => true];
		});
		$immich->expects($this->never())->method('addAssetsToAlbum');

		$res = $this->syncServiceWith($immich)->sync($this->userId, $tripId, 'alb-big-dedup');
		$this->assertSame(0, $res['pulled']);
		$this->assertSame(0, $res['pushed']);
		$this->assertFalse($res['hasMore']);
		$this->assertSame(0, $uploadIdx, 'Already-in-album photos must be linked by SHA-1 without uploading');

		$photos = Server::get(TripPhotoRepository::class)->findLiveByTrip($this->userId, $tripId);
		$this->assertCount($total, $photos);
		foreach ($photos as $photo) {
			$this->assertSame(TripPhoto::EXTERNAL_IMMICH, $photo->externalSource);
			$this->assertNotNull($photo->externalId);
		}
	}

	public function testSyncWithReadOnlyKeyLinksLocalPhotoAlreadyInAlbumWithoutDuplicating(): void {
		$tripId = $this->createTrip('ReadOnly Dedup');
		$localAlreadyInAlbum = $this->addLocalPhoto($tripId, 'shared.png', 'shared-bytes');
		$this->addLocalPhoto($tripId, 'local-only.png', 'local-only-bytes');

		$immich = $this->createMock(ImmichClient::class);
		$immich->method('isConfigured')->willReturn(true);
		$immich->method('getAlbum')->willReturn([
			'name' => 'ReadOnly Album',
			'assets' => [
				['id' => 'asset-shared', 'takenAt' => '2026-07-05T10:00:00', 'latitude' => null, 'longitude' => null, 'checksum' => self::immichChecksum(self::pngBytes('shared-bytes'))],
				['id' => 'asset-remote-only', 'takenAt' => '2026-07-05T11:00:00', 'latitude' => null, 'longitude' => null, 'checksum' => self::immichChecksum(self::pngBytes('remote-only-bytes'))],
			],
		]);
		$immich->method('uploadAsset')->willThrowException(new ImmichForbidden('read only'));

		$res = $this->syncServiceWith($immich)->sync($this->userId, $tripId, 'alb-ro-dedup');
		$this->assertSame(1, $res['pulled']);
		$this->assertSame(0, $res['pushed']);
		$this->assertTrue($res['readOnly']);

		$photos = Server::get(TripPhotoRepository::class)->findLiveByTrip($this->userId, $tripId);
		$this->assertCount(3, $photos, 'Must have local shared (linked), local-only, and remote-only — no duplicate');
		$reloaded = Server::get(TripPhotoRepository::class)->findOwned($this->userId, $localAlreadyInAlbum->id);
		$this->assertSame('asset-shared', $reloaded?->externalId);
	}

	public function testSyncLinksHiddenLocalPhotoAlreadyInAlbumKeepingItHiddenWithoutDuplicating(): void {
		$tripId = $this->createTrip('Hidden Dedup');
		$hiddenPhoto = $this->addLocalPhoto($tripId, 'blurry.png', 'blurry-bytes');
		Server::get(EntityWriter::class)->apply($this->userId, new Mutation(EntityType::TripPhoto->value, $hiddenPhoto->id, Mutation::UPSERT, $hiddenPhoto->version, ['hidden' => true]));

		$immich = $this->createMock(ImmichClient::class);
		$immich->method('isConfigured')->willReturn(true);
		$immich->method('getAlbum')->willReturn([
			'name' => 'Hidden Album',
			'assets' => [
				['id' => 'asset-blurry', 'takenAt' => '2026-07-09T10:00:00', 'latitude' => null, 'longitude' => null, 'checksum' => self::immichChecksum(self::pngBytes('blurry-bytes'))],
			],
		]);
		$immich->method('uploadAsset')->willReturn(['id' => 'asset-blurry', 'duplicate' => true]);
		$immich->expects($this->never())->method('addAssetsToAlbum');

		$res = $this->syncServiceWith($immich)->sync($this->userId, $tripId, 'alb-hidden');
		$this->assertSame(0, $res['pulled']);
		$this->assertSame(0, $res['pushed']);

		$photos = Server::get(TripPhotoRepository::class)->findLiveByTrip($this->userId, $tripId);
		$this->assertCount(1, $photos, 'Hidden local photo must not be duplicated when present in the album');
		$this->assertTrue($photos[0]->hidden, 'Hidden local photo must stay hidden');
		$this->assertSame('asset-blurry', $photos[0]->externalId);
		$this->assertSame(TripPhotoImporter::albumSyncKey(TripPhotoImporter::SOURCE_IMMICH, 'alb-hidden'), $photos[0]->syncedAlbumKey);
	}
}
