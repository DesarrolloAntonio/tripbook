<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\UserMigration;

use OCA\Tripbook\BackgroundJob\RecalculateTravel;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Service\PhotoFiles;
use OCA\Tripbook\Service\PhotoService;
use OCA\Tripbook\Service\SettingsService;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\UserMigration\ExportLayout;
use OCA\Tripbook\UserMigration\TripbookMigrator;
use OCP\BackgroundJob\IJobList;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Server;
use OCP\UserMigration\UserMigrationException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

final class TripbookMigratorTest extends TestCase {
	private const array TABLES = ['tripbook_memberships', 'tripbook_collections', 'tripbook_photos', 'tripbook_places', 'tripbook_travel', 'tripbook_users'];

	private IDBConnection $connection;
	private EntityWriter $writer;
	private TripbookMigrator $migrator;
	private IRootFolder $rootFolder;
	private IUser $source;
	private IUser $target;

	/** @var array{collection: string, placeWithCover: string, placeWithoutFile: string, coverPhoto: string, filePhoto: string, bareFilePhoto: string} */
	private array $ids;

	protected function setUp(): void {
		// See PhotoServiceTest: keeps the trash-bin storage wrapper of new users.
		\OC_Util::tearDownFS();
		$this->connection = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$this->migrator = Server::get(TripbookMigrator::class);
		$this->rootFolder = Server::get(IRootFolder::class);
		$users = Server::get(IUserManager::class);
		$suffix = bin2hex(random_bytes(6));
		$this->source = $users->createUser('migr-source-' . $suffix, 'Pw-' . bin2hex(random_bytes(16))) ?: throw new \RuntimeException('no user');
		$this->target = $users->createUser('migr-target-' . $suffix, 'Pw-' . bin2hex(random_bytes(16))) ?: throw new \RuntimeException('no user');
		$this->fillSource();
	}

	protected function tearDown(): void {
		while ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		Server::get(AfterCommit::class)->discardSince(0);
		$userIds = [$this->source->getUID(), $this->target->getUID()];
		foreach ($userIds as $userId) {
			Server::get(IUserManager::class)->get($userId)?->delete();
		}
		foreach (self::TABLES as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)->where($qb->expr()->in('user_id', $qb->createNamedParameter($userIds, IQueryBuilder::PARAM_STR_ARRAY)))->executeStatement();
		}
	}

	private function fillSource(): void {
		$uid = $this->source->getUID();
		$this->ids = [
			'collection' => Uuid::v7(),
			'placeWithCover' => Uuid::v7(),
			'placeWithoutFile' => Uuid::v7(),
			'coverPhoto' => Uuid::v7(),
			'filePhoto' => Uuid::v7(),
			'bareFilePhoto' => Uuid::v7(),
		];
		$this->write($uid, 'collection', $this->ids['collection'], ['name' => 'Segovia', 'description' => 'Province']);
		$this->write($uid, 'place', $this->ids['placeWithCover'], [
			'name' => 'Pedraza', 'description' => 'Walled village', 'latitude' => 41.1287, 'longitude' => -3.7978,
			'locationText' => 'Pedraza, Segovia', 'category' => 'place', 'status' => 'planned', 'rating' => 5,
			'link' => 'https://example.org', 'tags' => ['medieval', 'food'],
		]);
		$this->write($uid, 'place', $this->ids['placeWithoutFile'], ['name' => 'Anywhere']);
		$this->write($uid, 'membership', Uuid::v7(), ['placeId' => $this->ids['placeWithCover'], 'collectionId' => $this->ids['collection']]);
		$this->write($uid, 'photo', $this->ids['coverPhoto'], ['placeId' => $this->ids['placeWithCover'], 'position' => 0, 'caption' => 'Square', 'attribution' => 'Someone']);
		$this->write($uid, 'photo', $this->ids['filePhoto'], ['placeId' => $this->ids['placeWithCover'], 'position' => 1]);
		$this->write($uid, 'photo', $this->ids['bareFilePhoto'], ['placeId' => $this->ids['placeWithoutFile'], 'position' => 0, 'sourceUrl' => 'https://example.org/p']);
		Server::get(SettingsService::class)->update($uid, ['home' => ['lat' => 48.1374, 'lon' => 11.5755, 'label' => 'Munich'], 'photoFolder' => 'Trips']);
		$photos = Server::get(PhotoService::class);
		foreach (['coverPhoto' => 0xff0000, 'filePhoto' => 0x00ff00] as $key => $color) {
			$photos->storeContent($uid, $this->ids[$key], 'image/png', self::stream(self::image($color)));
		}
		$this->write($uid, 'place', $this->ids['placeWithCover'], ['coverPhotoId' => $this->ids['coverPhoto']], true);
	}

	/** @param array<string, mixed> $fields */
	private function write(string $uid, string $type, string $id, array $fields, bool $update = false): void {
		$base = $update ? (Server::get(PlaceRepository::class)->findOwned($uid, $id)?->version) : null;
		$result = $this->writer->apply($uid, new Mutation($type, $id, Mutation::UPSERT, $base, $fields));
		$this->assertSame('applied', $result->status, json_encode($result->server) ?: '');
	}

	private static function image(int $rgb): string {
		$image = imagecreatetruecolor(8, 8);
		imagefill($image, 0, 0, $rgb);
		ob_start();
		imagepng($image);
		return (string)ob_get_clean();
	}

	/** @return resource */
	private static function stream(string $bytes) {
		$stream = fopen('php://temp', 'r+b');
		self::assertIsResource($stream);
		fwrite($stream, $bytes);
		rewind($stream);
		return $stream;
	}

	private function export(): InMemoryArchive {
		$archive = new InMemoryArchive();
		$archive->setMigratorVersions([$this->migrator->getId() => $this->migrator->getVersion()]);
		$this->migrator->export($this->source, $archive, new BufferedOutput());
		return $archive;
	}

	/** What the files migrator does: the source's Files arrive in the target's Files. */
	private function copyFiles(): void {
		$sourceFolder = $this->rootFolder->getUserFolder($this->source->getUID());
		$targetFolder = $this->rootFolder->getUserFolder($this->target->getUID());
		$this->copyInto($sourceFolder->get('Trips'), $targetFolder->newFolder('Trips'));
	}

	private function copyInto(Folder $from, Folder $to): void {
		foreach ($from->getDirectoryListing() as $node) {
			if ($node instanceof Folder) {
				$this->copyInto($node, $to->newFolder($node->getName()));
			} else {
				$to->newFile($node->getName(), (string)$node->getContent());
			}
		}
	}

	/** The ids are unique on the server, so the export can only be imported once its source is gone. */
	private function deleteSource(): void {
		$this->source->delete();
	}

	private function import(InMemoryArchive $archive): string {
		$output = new BufferedOutput();
		$this->migrator->import($this->target, $archive, $output);
		return $output->fetch();
	}

	public function testRoundTripGivesTheTargetIdenticalData(): void {
		$archive = $this->export();
		$this->copyFiles();
		$this->deleteSource();

		$this->import($archive);

		$again = new InMemoryArchive();
		$this->migrator->export($this->target, $again, new BufferedOutput());
		$this->assertSame($archive->files, $again->files);
		$place = Server::get(PlaceRepository::class)->findOwned($this->target->getUID(), $this->ids['placeWithCover']);
		$this->assertSame($this->ids['coverPhoto'], $place?->coverPhotoId);
	}

	public function testPhotosAreRelinkedToTheImportedFilesAndTravelIsQueued(): void {
		$archive = $this->export();
		$this->copyFiles();
		$this->deleteSource();

		$this->import($archive);

		$photos = Server::get(PhotoRepository::class)->findAllLive($this->target->getUID());
		$this->assertCount(3, $photos);
		$byId = [];
		foreach ($photos as $photo) {
			$byId[$photo->id] = $photo;
		}
		$file = Server::get(PhotoFiles::class)->find($this->target->getUID(), $byId[$this->ids['coverPhoto']]->fileId);
		$this->assertNotNull($file);
		$this->assertSame('image/png', $byId[$this->ids['coverPhoto']]->mime);
		$this->assertNull($byId[$this->ids['bareFilePhoto']]->fileId);
		$this->assertTrue(Server::get(IJobList::class)->has(RecalculateTravel::class, ['userId' => $this->target->getUID()]));
	}

	public function testPhotoFilesAreTakenFromTheExportWhenTheFilesWereNotImportedYet(): void {
		$archive = $this->export();
		$sourceFolder = $this->rootFolder->getUserFolder($this->source->getUID());
		foreach (['coverPhoto', 'filePhoto'] as $key) {
			$photo = Server::get(PhotoRepository::class)->findOwned($this->source->getUID(), $this->ids[$key]);
			$path = Server::get(PhotoFiles::class)->relativePath($this->source->getUID(), $photo?->fileId);
			$this->assertNotNull($path);
			$archive->files[ExportLayout::FILES_MIGRATOR_ROOT . $path] = (string)$sourceFolder->get($path)->getContent();
		}
		$this->deleteSource();

		$report = $this->import($archive);

		$this->assertStringContainsString('2 with their file', $report);
		$photo = Server::get(PhotoRepository::class)->findOwned($this->target->getUID(), $this->ids['coverPhoto']);
		$this->assertNotNull(Server::get(PhotoFiles::class)->find($this->target->getUID(), $photo?->fileId));
	}

	public function testAnAccountWithTripbookDataIsRefused(): void {
		$archive = $this->export();
		$this->write($this->target->getUID(), 'place', Uuid::v7(), ['name' => 'Mine']);

		$this->expectException(UserMigrationException::class);
		$this->expectExceptionMessage('already has Tripbook data');
		try {
			$this->import($archive);
		} finally {
			$this->assertCount(1, Server::get(PlaceRepository::class)->findAllLive($this->target->getUID()));
		}
	}

	public function testAnUnknownSchemaVersionIsRejected(): void {
		$archive = $this->export();
		$archive->files[ExportLayout::META] = json_encode([ExportLayout::META_SCHEMA_VERSION => ExportLayout::SCHEMA_VERSION + 1]);

		try {
			$this->import($archive);
			$this->fail('The import must be rejected');
		} catch (UserMigrationException $e) {
			$this->assertStringContainsString('Unsupported Tripbook export version', $e->getMessage());
		}
		$this->assertSame([], Server::get(PlaceRepository::class)->findAllLive($this->target->getUID()));
	}

	public function testIdsStillUsedByAnotherAccountAreReported(): void {
		$archive = $this->export();

		$this->expectException(UserMigrationException::class);
		$this->expectExceptionMessage('another account');
		$this->import($archive);
	}

	public function testANewerMigratorVersionCannotBeImported(): void {
		$archive = $this->export();
		$archive->setMigratorVersions([$this->migrator->getId() => $this->migrator->getVersion() + 1]);

		$this->assertFalse($this->migrator->canImport($archive));
	}

	public function testAPhotoWhoseFileIsMissingIsSkippedAndReported(): void {
		$archive = $this->export();
		$this->deleteSource();

		$report = $this->import($archive);

		$photos = Server::get(PhotoRepository::class)->findAllLive($this->target->getUID());
		$this->assertSame([$this->ids['bareFilePhoto']], array_column(array_map(static fn ($p): array => ['id' => $p->id], $photos), 'id'));
		$this->assertStringContainsString('Skipping photo ' . $this->ids['coverPhoto'], $report);
		$this->assertStringContainsString('2 skipped', $report);
		$place = Server::get(PlaceRepository::class)->findOwned($this->target->getUID(), $this->ids['placeWithCover']);
		$this->assertNotNull($place);
		$this->assertNull($place->coverPhotoId);
	}
}
