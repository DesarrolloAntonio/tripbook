<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Service;

use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Service\PhotoFiles;
use OCA\Tripbook\Service\TripPhotoImporter;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Uuid;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class TripPhotoImporterTest extends TestCase {
	private const array TABLES = ['tripbook_trips', 'tripbook_trip_photos', 'tripbook_stops', 'tripbook_users'];
	private const string FIXTURES = __DIR__ . '/../../fixtures/trip/';

	private IDBConnection $connection;
	private EntityWriter $writer;
	private TripPhotoImporter $importer;
	private TripPhotoRepository $photos;
	private TripRepository $trips;
	private IRootFolder $rootFolder;
	private string $userId;
	private string $otherUserId;

	protected function setUp(): void {
		\OC_Util::tearDownFS();
		$this->connection = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$this->importer = Server::get(TripPhotoImporter::class);
		$this->photos = Server::get(TripPhotoRepository::class);
		$this->trips = Server::get(TripRepository::class);
		$this->rootFolder = Server::get(IRootFolder::class);
		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'tpimport-' . $suffix;
		$this->otherUserId = 'tpimport-other-' . $suffix;
		$users = Server::get(IUserManager::class);
		$users->createUser($this->userId, 'Pw-' . bin2hex(random_bytes(16)));
		$users->createUser($this->otherUserId, 'Pw-' . bin2hex(random_bytes(16)));
	}

	protected function tearDown(): void {
		while ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		$users = Server::get(IUserManager::class);
		foreach ([$this->userId, $this->otherUserId] as $uid) {
			$users->get($uid)?->delete();
		}
		foreach (self::TABLES as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->in('user_id', $qb->createNamedParameter([$this->userId, $this->otherUserId], IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
	}

	private function trip(?string $userId = null): string {
		$id = Uuid::v7();
		$result = $this->writer->apply($userId ?? $this->userId, new Mutation('trip', $id, Mutation::UPSERT, null, ['name' => 'Iceland']));
		$this->assertSame(ApplyResult::APPLIED, $result->status);
		return $id;
	}

	private function folder(string $path, ?string $userId = null): Folder {
		$folder = $this->rootFolder->getUserFolder($userId ?? $this->userId);
		foreach (explode('/', $path) as $name) {
			$folder = $folder->nodeExists($name) ? $folder->get($name) : $folder->newFolder($name);
			$this->assertInstanceOf(Folder::class, $folder);
		}
		return $folder;
	}

	/** Uploads a fixture photo and returns its file id. */
	private function upload(string $fixture, string $path = 'Iceland', ?string $userId = null): int {
		return $this->folder($path, $userId)->newFile($fixture, (string)file_get_contents(self::FIXTURES . $fixture))->getId();
	}

	public function testImportsAlbumFiles(): void {
		$tripId = $this->trip();
		$first = $this->upload('day1-geotagged.jpg');
		$second = $this->upload('day2-geotagged.jpg');

		$result = $this->importer->importFiles($this->userId, $tripId, [$first, $second], 'Iceland 2026');

		$this->assertSame([2, 0, 0], [$result->added, $result->restored, $result->skipped]);
		$photos = $this->photos->findLiveByTrip($this->userId, $tripId);
		$this->assertEqualsCanonicalizing([$first, $second], array_map(static fn ($p): int => $p->fileId, $photos));
		$byFile = array_column(array_map(static fn ($p): array => ['fileId' => $p->fileId, 'takenAt' => $p->takenAt, 'latitude' => $p->latitude], $photos), null, 'fileId');
		$this->assertSame('2026-08-12T23:59:00', $byFile[$first]['takenAt']);
		$this->assertEqualsWithDelta(64.1355, $byFile[$first]['latitude'], 0.0001);
		$versions = array_unique(array_map(static fn ($p): int => $p->version, $photos));
		$this->assertCount(1, $versions, 'one import, one version');
		$trip = $this->trips->findOwned($this->userId, $tripId);
		$this->assertSame($versions[0] ?? null, $trip?->version, 'the trip follows its photos');
		$this->assertEquals(['kind' => 'album', 'ref' => 'Iceland 2026'], $trip?->source);
	}

	public function testAnImportGroupsThePhotosIntoStopsInItsOwnVersion(): void {
		$tripId = $this->trip();
		$files = [$this->upload('day1-geotagged.jpg'), $this->upload('day2-geotagged.jpg'), $this->upload('day2-no-position.jpg')];

		$this->importer->importFiles($this->userId, $tripId, $files);

		$stops = Server::get(StopRepository::class)->findLiveByTrip($this->userId, $tripId);
		$this->assertCount(2, $stops, 'one stop for each spot; the photo without position is hours away from both');
		$version = $this->trips->findOwned($this->userId, $tripId)?->version;
		$this->assertSame([$version, $version], [$stops[0]->version, $stops[1]->version]);
		$placed = array_filter($this->photos->findLiveByTrip($this->userId, $tripId), static fn ($p): bool => $p->stopId !== null);
		$this->assertCount(2, $placed);
	}

	public function testImportsPhotoWithoutPosition(): void {
		$tripId = $this->trip();
		$this->importer->importFiles($this->userId, $tripId, [$this->upload('day2-no-position.jpg')]);

		$photo = $this->photos->findLiveByTrip($this->userId, $tripId)[0] ?? null;
		$this->assertSame('2026-08-13T12:30:00', $photo?->takenAt);
		$this->assertNull($photo?->latitude);
		$this->assertNull($photo?->longitude);
	}

	public function testSkipsForeignAndNonImageFiles(): void {
		$tripId = $this->trip();
		$foreign = $this->upload('day1-geotagged.jpg', 'Iceland', $this->otherUserId);
		$folder = $this->folder('Iceland')->getId();
		$text = $this->folder('Iceland')->newFile('notes.txt', 'Ring road')->getId();

		$result = $this->importer->importFiles($this->userId, $tripId, [$foreign, $folder, $text, 999_999_999]);

		$this->assertSame([0, 0, 4], [$result->added, $result->restored, $result->skipped]);
		$this->assertSame([], $this->photos->findLiveByTrip($this->userId, $tripId));
		$this->assertNull($this->trips->findOwned($this->userId, $tripId)?->source, 'nothing imported, nothing written');
	}

	public function testReimportDoesNotDuplicateAndUnhides(): void {
		$tripId = $this->trip();
		$fileIds = [$this->upload('day1-geotagged.jpg'), $this->upload('day2-geotagged.jpg')];
		$this->importer->importFiles($this->userId, $tripId, $fileIds);
		$hidden = $this->photos->findLiveByTrip($this->userId, $tripId)[0];
		$this->writer->apply($this->userId, new Mutation('tripPhoto', $hidden->id, Mutation::UPSERT, $hidden->version, ['hidden' => true]));

		$result = $this->importer->importFiles($this->userId, $tripId, $fileIds);

		$this->assertSame([0, 1, 0], [$result->added, $result->restored, $result->skipped]);
		$photos = $this->photos->findLiveByTrip($this->userId, $tripId);
		$this->assertCount(2, $photos);
		$this->assertSame([false, false], array_map(static fn ($p): bool => $p->hidden, $photos));
	}

	public function testOnlyNewAddsNewPhotosWithoutUnhidingHiddenOnes(): void {
		$tripId = $this->trip();
		$first = $this->upload('day1-geotagged.jpg');
		$this->importer->importFiles($this->userId, $tripId, [$first]);
		$hidden = $this->photos->findLiveByTrip($this->userId, $tripId)[0];
		$this->writer->apply($this->userId, new Mutation('tripPhoto', $hidden->id, Mutation::UPSERT, $hidden->version, ['hidden' => true]));
		$second = $this->upload('day2-geotagged.jpg');

		$result = $this->importer->importFiles($this->userId, $tripId, [$first, $second], onlyNew: true);

		$this->assertSame([1, 0, 0], [$result->added, $result->restored, $result->skipped]);
		$this->assertTrue($this->photos->findOwned($this->userId, $hidden->id)?->hidden);
	}

	public function testImportFolderWalksSubfoldersAndSkipsFoldersHiddenFromPhotos(): void {
		$tripId = $this->trip();
		$this->upload('day1-geotagged.jpg', 'Iceland');
		$this->upload('day2-geotagged.jpg', 'Iceland/South');
		// The app's own photo folder carries the marker that keeps it out of Photos.
		$this->upload('day2-no-position.jpg', 'Tripbook/some-place');
		$this->folder('Tripbook')->newFile(PhotoFiles::NOMEDIA);
		$root = $this->rootFolder->getUserFolder($this->userId);

		$result = $this->importer->importFolder($this->userId, $tripId, $root->getId());

		$this->assertSame(2, $result->added);
		$this->assertCount(2, $this->photos->findLiveByTrip($this->userId, $tripId));
		$this->assertEquals(['kind' => 'folder', 'ref' => (string)$root->getId()], $this->trips->findOwned($this->userId, $tripId)?->source);
	}

	public function testMoreThanTheLimitIsRejected(): void {
		$this->expectException(ValidationFailed::class);
		$this->importer->importFiles($this->userId, $this->trip(), range(1, TripPhotoImporter::MAX_FILES + 1));
	}

	public function testAFolderWithMoreImagesThanTheLimitIsRejected(): void {
		$folder = $this->folder('Big');
		for ($i = 0; $i <= TripPhotoImporter::MAX_FILES; $i++) {
			$folder->newFile("photo-$i.jpg", 'x');
		}

		$this->expectException(ValidationFailed::class);
		$this->importer->importFolder($this->userId, $this->trip(), $folder->getId());
	}

	public function testTheTripMustBeALiveTripOfTheUser(): void {
		$fileId = $this->upload('day1-geotagged.jpg');
		$deleted = $this->trip();
		$this->writer->apply($this->userId, new Mutation('trip', $deleted, Mutation::DELETE, null, []));

		foreach ([$this->trip($this->otherUserId), $deleted, Uuid::v7()] as $tripId) {
			try {
				$this->importer->importFiles($this->userId, $tripId, [$fileId]);
				$this->fail('imported into ' . $tripId);
			} catch (NotFound) {
				$this->addToAssertionCount(1);
			}
		}
	}

	public function testAFolderThatIsNotAFolderOfTheUserIsNotFound(): void {
		$this->expectException(NotFound::class);
		$this->importer->importFolder($this->userId, $this->trip(), $this->folder('Iceland', $this->otherUserId)->getId());
	}
}
