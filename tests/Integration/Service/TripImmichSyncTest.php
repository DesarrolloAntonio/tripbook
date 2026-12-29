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

	private function addLocalPhoto(string $tripId, string $name): void {
		$bytes = base64_decode(self::PNG_BASE64, true);
		$this->assertIsString($bytes);
		$folder = Server::get(IRootFolder::class)->getUserFolder($this->userId);
		$file = $folder->newFile($name, $bytes);
		Server::get(TripPhotoImporter::class)->importFiles($this->userId, $tripId, [$file->getId()]);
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
			->with('test-immich-key', 'alb-kyoto-1', ['asset-ramen-1']);
		$immich->method('getAlbum')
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
		$this->assertEquals(['kind' => 'immich', 'ref' => 'alb-kyoto-1'], $created['trip']['source']);

		// The local TripPhoto row now also carries externalSource/externalId.
		$photosAfterCreate = Server::get(TripPhotoRepository::class)->findLiveByTrip($this->userId, $tripId);
		$this->assertCount(1, $photosAfterCreate);
		$this->assertNotNull($photosAfterCreate[0]->fileId);
		$this->assertSame(TripPhoto::EXTERNAL_IMMICH, $photosAfterCreate[0]->externalSource);
		$this->assertSame('asset-ramen-1', $photosAfterCreate[0]->externalId);

		// A subsequent sync pulls ONLY the new temple photo and does NOT duplicate ramen.png!
		$second = $service->sync($this->userId, $tripId);
		$this->assertSame(1, $second['pulled']);
		$this->assertSame(0, $second['pushed']);
		$this->assertCount(2, Server::get(TripPhotoRepository::class)->findLiveByTrip($this->userId, $tripId));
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
}
