<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Service;

use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Http\ImmichClient;
use OCA\Tripbook\Service\ImmichCredentials;
use OCA\Tripbook\Service\PhotoFacts;
use OCA\Tripbook\Service\StopNameQueue;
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
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class ImmichTripImportTest extends TestCase {
	private string $userId;
	private ImmichCredentials $credentials;

	protected function setUp(): void {
		$this->userId = 'immich-test-' . bin2hex(random_bytes(6));
		$this->credentials = Server::get(ImmichCredentials::class);
	}

	protected function tearDown(): void {
		$this->credentials->deleteKey($this->userId);
		$db = Server::get(IDBConnection::class);
		foreach (['tripbook_trip_photos', 'tripbook_stops', 'tripbook_trips', 'tripbook_users'] as $table) {
			$qb = $db->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($this->userId)))
				->executeStatement();
		}
	}

	private function createTrip(string $name): string {
		$id = Uuid::v7();
		Server::get(EntityWriter::class)->apply($this->userId, new Mutation(EntityType::Trip->value, $id, Mutation::UPSERT, null, ['name' => $name]));
		return $id;
	}

	private function importerWith(ImmichClient $immich): TripPhotoImporter {
		return new TripPhotoImporter(
			Server::get(IDBConnection::class),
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
		);
	}

	public function testCredentialsEncryptDecryptAndDelete(): void {
		$this->assertFalse($this->credentials->hasKey($this->userId));
		$this->credentials->setKey($this->userId, 'immich-secret-token');
		$this->assertTrue($this->credentials->hasKey($this->userId));
		$this->assertSame('immich-secret-token', $this->credentials->getKey($this->userId));

		$this->credentials->deleteKey($this->userId);
		$this->assertFalse($this->credentials->hasKey($this->userId));
		$this->assertNull($this->credentials->getKey($this->userId));
	}

	public function testImportImmichAlbumCreatesZeroCopyPhotosDeduplicatesAndRefreshesMetadata(): void {
		$this->credentials->setKey($this->userId, 'key-123');
		$tripId = $this->createTrip('Iceland');

		$albumAssets = [
			['id' => 'immich-a1', 'takenAt' => '2026-08-12T10:00:00', 'latitude' => 64.3104, 'longitude' => -20.3024],
			['id' => 'immich-a2', 'takenAt' => '2026-08-12T10:05:00', 'latitude' => 64.3106, 'longitude' => -20.3025],
		];
		$immich = $this->createMock(ImmichClient::class);
		$immich->method('isConfigured')->willReturn(true);
		$immich->method('getAlbum')->willReturnCallback(static function () use (&$albumAssets): array {
			return ['name' => 'Iceland', 'assets' => $albumAssets];
		});

		$importer = $this->importerWith($immich);
		$first = $importer->importImmichAlbum($this->userId, $tripId, 'album-uuid-1');

		$this->assertSame(2, $first->added);
		$this->assertSame(0, $first->restored);

		$trip = Server::get(TripRepository::class)->findOwned($this->userId, $tripId);
		$this->assertNotNull($trip);
		$this->assertEquals(['kind' => TripPhotoImporter::SOURCE_IMMICH, 'ref' => 'album-uuid-1'], $trip->source);

		$photos = Server::get(TripPhotoRepository::class)->findLiveByTrip($this->userId, $tripId);
		$this->assertCount(2, $photos);
		foreach ($photos as $photo) {
			$this->assertNull($photo->fileId);
			$this->assertSame(TripPhoto::EXTERNAL_IMMICH, $photo->externalSource);
			$this->assertNotNull($photo->stopId);
		}

		// Re-importing the same album with one new asset adds only the new one.
		$albumAssets[] = ['id' => 'immich-a3', 'takenAt' => '2026-08-13T09:00:00', 'latitude' => 63.4186, 'longitude' => -19.006];
		$second = $importer->importImmichAlbum($this->userId, $tripId, 'album-uuid-1', true);
		$this->assertSame(1, $second->added);

		// Refresh updates changed EXIF from Immich in a single album fetch.
		$albumAssets[0]['latitude'] = 64.3200;
		$refresh = $importer->refresh($this->userId, $tripId);
		$this->assertSame(['updated' => 1, 'unchanged' => 2, 'missing' => 0], $refresh);
	}

	public function testImportImmichDateRangeImportsAssetsAndRejectsInvertedRange(): void {
		$this->credentials->setKey($this->userId, 'key-123');
		$tripId = $this->createTrip('Weekend');

		$immich = $this->createMock(ImmichClient::class);
		$immich->method('isConfigured')->willReturn(true);
		$immich->expects($this->once())
			->method('searchAssetsByDate')
			->with('key-123', '2026-08-10', '2026-08-12')
			->willReturn([
				['id' => 'immich-r1', 'takenAt' => '2026-08-11T12:00:00', 'latitude' => 40.4168, 'longitude' => -3.7038],
			]);

		$importer = $this->importerWith($immich);
		$result = $importer->importImmichDateRange($this->userId, $tripId, '2026-08-10', '2026-08-12');
		$this->assertSame(1, $result->added);

		$this->expectException(ValidationFailed::class);
		$importer->importImmichDateRange($this->userId, $tripId, '2026-08-15', '2026-08-10');
	}
}
