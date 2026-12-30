<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\UserMigration;

use OCA\Tripbook\BackgroundJob\LinkAttachmentFiles;
use OCA\Tripbook\BackgroundJob\LinkPhotoFiles;
use OCA\Tripbook\BackgroundJob\LinkTripPhotoFiles;
use OCA\Tripbook\BackgroundJob\RecalculateTravel;
use OCA\Tripbook\Db\ChecklistItemRepository;
use OCA\Tripbook\Db\ChecklistTemplateRepository;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripBookingRepository;
use OCA\Tripbook\Db\TripExpenseRepository;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Service\PhotoFiles;
use OCA\Tripbook\Service\PhotoService;
use OCA\Tripbook\Service\SettingsService;
use OCA\Tripbook\Service\TripPhotoImporter;
use OCA\Tripbook\Service\TripPhotos;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\EntityType;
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

final class TripbookMigratorTest extends TestCase {
	private const array TABLES = ['tripbook_memberships', 'tripbook_collections', 'tripbook_categories', 'tripbook_trips', 'tripbook_trip_photos', 'tripbook_stops', 'tripbook_trip_checklists', 'tripbook_checklist_templates', 'tripbook_trip_bookings', 'tripbook_trip_expenses', 'tripbook_photos', 'tripbook_places', 'tripbook_travel', 'tripbook_users'];

	private IDBConnection $connection;
	private EntityWriter $writer;
	private TripbookMigrator $migrator;
	private IRootFolder $rootFolder;
	private IUser $source;
	private IUser $target;

	/** @var array{collection: string, category: string, placeWithCover: string, placeWithoutFile: string, coverPhoto: string, filePhoto: string, bareFilePhoto: string, trip: string} */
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
			'category' => Uuid::v7(),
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
		$this->write($uid, 'category', $this->ids['category'], ['name' => 'Viewpoints', 'icon' => 'binoculars', 'color' => 'teal']);
		$this->write($uid, 'place', $this->ids['placeWithoutFile'], ['name' => 'Anywhere', 'category' => $this->ids['category']]);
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
		$this->fillTrip($uid);
	}

	/** A trip with three photos in the source's Files (Iceland/): the cover, a hidden one and another. */
	private function fillTrip(string $uid): void {
		$this->ids['trip'] = Uuid::v7();
		$this->write($uid, 'trip', $this->ids['trip'], ['name' => 'Iceland', 'startDate' => '2026-08-12', 'notes' => 'Ring road', 'dayNotes' => ['2026-08-12' => 'Sunny start']]);
		$folder = $this->rootFolder->getUserFolder($uid)->newFolder('Iceland');
		$fileIds = [];
		foreach (['day1-geotagged.jpg', 'day2-geotagged.jpg', 'day2-no-position.jpg'] as $name) {
			$fileIds[] = $folder->newFile($name, (string)file_get_contents(__DIR__ . '/../../fixtures/trip/' . $name))->getId();
		}
		Server::get(TripPhotoImporter::class)->importFiles($uid, $this->ids['trip'], $fileIds, 'Iceland');
		$photos = Server::get(TripPhotos::class)->ofTrip($uid, $this->ids['trip']);
		$hidden = $photos[2];
		$this->assertSame('applied', $this->writer->apply($uid, new Mutation('tripPhoto', $hidden->id, Mutation::UPSERT, $hidden->version, ['hidden' => true]))->status);
		$this->ids['stop'] = (string)$photos[0]->stopId;
		$stop = Server::get(StopRepository::class)->findOwned($uid, $this->ids['stop']);
		$this->assertSame('applied', $this->writer->apply($uid, new Mutation('stop', $this->ids['stop'], Mutation::UPSERT, $stop?->version, ['name' => 'Reykjavik', 'placeId' => $this->ids['placeWithCover'], 'match' => 'confirmed', 'note' => 'Harbour walk', 'date' => '2026-08-12', 'latitude' => 64.1466, 'longitude' => -21.9426, 'position' => 0]))->status);
		$trip = Server::get(TripRepository::class)->findOwned($uid, $this->ids['trip']);
		$this->assertSame('applied', $this->writer->apply($uid, new Mutation('trip', $this->ids['trip'], Mutation::UPSERT, $trip?->version, ['coverPhotoId' => $photos[0]->id]))->status);
	}

	/** @return list<array{id: string, takenAt: ?string, hidden: bool, stopId: ?string, file: ?string}> the target's trip photos, by when they were taken */
	private function targetTripPhotos(): array {
		$uid = $this->target->getUID();
		$folder = $this->rootFolder->getUserFolder($uid);
		return array_map(static fn (TripPhoto $photo): array => [
			'id' => $photo->id,
			'takenAt' => $photo->takenAt,
			'hidden' => $photo->hidden,
			'stopId' => $photo->stopId,
			'file' => $folder->getFirstNodeById($photo->fileId)?->getName(),
		], Server::get(TripPhotos::class)->ofTrip($uid, $this->ids['trip']));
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

	/** What the files migrator does: the listed top-level folders of the source's Files arrive in the target's Files. */
	private function copyFiles(string ...$folders): void {
		$sourceFolder = $this->rootFolder->getUserFolder($this->source->getUID());
		$targetFolder = $this->rootFolder->getUserFolder($this->target->getUID());
		foreach ($folders as $name) {
			$this->copyInto($sourceFolder->get($name), $targetFolder->newFolder($name));
		}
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

	/** What the job list does once the whole user import has finished. */
	private function runLinkJobs(): void {
		$jobs = Server::get(IJobList::class);
		// The job list hands out one shared instance per class, re-armed for each row, so read
		// every row first and start them afterwards.
		$queued = [];
		foreach ([LinkPhotoFiles::class, LinkTripPhotoFiles::class, LinkAttachmentFiles::class] as $class) {
			foreach ($jobs->getJobsIterator($class, null, 0) as $job) {
				$argument = $job->getArgument();
				if (is_array($argument) && ($argument['userId'] ?? null) === $this->target->getUID()) {
					$queued[] = [$class, $job->getId(), $argument];
				}
			}
		}
		foreach ($queued as [$class, $id, $argument]) {
			$job = Server::get($class);
			$job->setId($id);
			$job->setArgument($argument);
			$job->start($jobs);
		}
	}

	/** @return array<string, ?int> file id of each photo of the target, by photo id */
	private function targetFileIds(): array {
		$fileIds = [];
		foreach (Server::get(PhotoRepository::class)->findAllLive($this->target->getUID()) as $photo) {
			$fileIds[$photo->id] = $photo->fileId;
		}
		return $fileIds;
	}

	private function targetPath(string $photoId): ?string {
		return Server::get(PhotoFiles::class)->relativePath($this->target->getUID(), $this->targetFileIds()[$photoId]);
	}

	public function testRoundTripGivesTheTargetIdenticalData(): void {
		$archive = $this->export();
		$this->copyFiles('Trips', 'Iceland');
		$this->deleteSource();

		$this->import($archive);
		$this->runLinkJobs();

		$again = new InMemoryArchive();
		$this->migrator->export($this->target, $again, new BufferedOutput());
		$this->assertSame($archive->files, $again->files);
		$place = Server::get(PlaceRepository::class)->findOwned($this->target->getUID(), $this->ids['placeWithCover']);
		$this->assertSame($this->ids['coverPhoto'], $place?->coverPhotoId);
	}

	public function testPhotosAreLinkedByTheJobAndTravelIsQueued(): void {
		$archive = $this->export();
		$this->copyFiles('Trips');
		$this->deleteSource();

		$this->import($archive);

		$this->assertNull($this->targetFileIds()[$this->ids['coverPhoto']], 'the files are only linked once the import has finished');
		$this->runLinkJobs();
		$fileIds = $this->targetFileIds();
		$this->assertNotNull($fileIds[$this->ids['coverPhoto']]);
		$this->assertNotNull($fileIds[$this->ids['filePhoto']]);
		$this->assertNull($fileIds[$this->ids['bareFilePhoto']]);
		$this->assertTrue(Server::get(IJobList::class)->has(RecalculateTravel::class, ['userId' => $this->target->getUID(), 'placeId' => $this->ids['placeWithCover']]));
	}

	public function testAPhotoFileMovedOrRenamedBeforeTheExportIsFoundAtItsNewPath(): void {
		$sourceFolder = $this->rootFolder->getUserFolder($this->source->getUID());
		$photo = Server::get(PhotoRepository::class)->findOwned($this->source->getUID(), $this->ids['filePhoto']);
		$file = Server::get(PhotoFiles::class)->find($this->source->getUID(), $photo?->fileId);
		$this->assertNotNull($file);
		$sourceFolder->newFolder('Holidays');
		$file->move($sourceFolder->getPath() . '/Holidays/renamed.png');
		$archive = $this->export();
		$this->copyFiles('Trips', 'Holidays');
		$this->deleteSource();

		$this->import($archive);
		$this->runLinkJobs();

		$this->assertSame('Holidays/renamed.png', $this->targetPath($this->ids['filePhoto']));
		$this->assertNotNull($this->targetPath($this->ids['coverPhoto']));
	}

	public function testAPhotoWhoseFileIsMissingStaysWithoutFileAndTheOthersAreLinked(): void {
		$archive = $this->export();
		$this->copyFiles('Trips');
		$this->deleteSource();
		$target = $this->rootFolder->getUserFolder($this->target->getUID());
		$photos = $archive->files[ExportLayout::entities(EntityType::Photo)];
		$missing = array_values(array_filter(array_column(json_decode($photos, true), 'path')))[0];
		$target->get($missing)->delete();

		$this->import($archive);
		$this->runLinkJobs();

		$fileIds = $this->targetFileIds();
		$this->assertCount(3, $fileIds);
		$this->assertSame(2, count(array_filter($fileIds, static fn (?int $id): bool => $id === null)));
	}

	public function testAFailureOfOnePhotoDoesNotStopTheOthers(): void {
		$archive = $this->export();
		$this->copyFiles('Trips');
		$this->deleteSource();
		$this->import($archive);
		$this->writer->apply($this->target->getUID(), new Mutation('photo', $this->ids['coverPhoto'], Mutation::DELETE, null, []));

		$this->runLinkJobs();

		$this->assertNotNull($this->targetFileIds()[$this->ids['filePhoto']]);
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

	public function testIdsStillUsedByAnotherAccountAreReportedBeforeAnythingIsWritten(): void {
		$archive = $this->export();

		try {
			$this->import($archive);
			$this->fail('The import must be refused');
		} catch (UserMigrationException $e) {
			$this->assertStringContainsString('already exists on this server', $e->getMessage());
		}
		$this->assertSame([], Server::get(PlaceRepository::class)->findAllLive($this->target->getUID()));
	}

	public function testAFailedImportChangesNothingNotEvenTheSettings(): void {
		$archive = $this->export();
		$this->deleteSource();
		$places = json_decode($archive->files[ExportLayout::entities(EntityType::Place)], true);
		$places[1]['category'] = 'not-a-category';
		$archive->files[ExportLayout::entities(EntityType::Place)] = json_encode($places);

		try {
			$this->import($archive);
			$this->fail('The import must fail');
		} catch (UserMigrationException $e) {
			$this->assertStringContainsString('Could not import place', $e->getMessage());
		}

		$this->assertSame([], Server::get(PlaceRepository::class)->findAllLive($this->target->getUID()));
		$settings = Server::get(SettingsService::class)->get($this->target->getUID());
		$this->assertNull($settings['home']);
		$this->assertSame('Tripbook', $settings['photoFolder']);
	}

	public function testAReferenceToSomethingNotInTheExportIsReportedGenerically(): void {
		$archive = $this->export();
		$this->deleteSource();
		$memberships = json_decode($archive->files[ExportLayout::entities(EntityType::Membership)], true);
		$memberships[0]['placeId'] = Uuid::v7();
		$archive->files[ExportLayout::entities(EntityType::Membership)] = json_encode($memberships);

		$this->expectException(UserMigrationException::class);
		$this->expectExceptionMessage('refers to something that is not in the export');
		$this->import($archive);
	}

	public function testAnExportOfTheFirstVersionHasNoCategoriesAndIsStillImported(): void {
		$archive = $this->export();
		$this->deleteSource();
		$archive->setMigratorVersions([$this->migrator->getId() => 1]);
		unset($archive->files[ExportLayout::entities(EntityType::Category)]);
		$places = json_decode($archive->files[ExportLayout::entities(EntityType::Place)], true);
		$places = array_map(static fn (array $place): array => [...$place, 'category' => 'general'], $places);
		$archive->files[ExportLayout::entities(EntityType::Place)] = json_encode($places);

		$this->import($archive);

		$this->assertCount(2, Server::get(PlaceRepository::class)->findAllLive($this->target->getUID()));
	}

	public function testTripsComeAlongAndTheirPhotosAreLinkedByTheJob(): void {
		$sourcePhotos = Server::get(TripPhotos::class)->ofTrip($this->source->getUID(), $this->ids['trip']);
		$archive = $this->export();
		$this->copyFiles('Trips', 'Iceland');
		$this->deleteSource();

		$this->import($archive);

		$trip = Server::get(TripRepository::class)->findOwned($this->target->getUID(), $this->ids['trip']);
		$this->assertSame(['Iceland', '2026-08-12', 'Ring road', null], [$trip?->name, $trip?->startDate, $trip?->notes, $trip?->source]);
		$this->assertSame([], $this->targetTripPhotos(), 'the files are only linked once the import has finished');
		$this->runLinkJobs();
		$this->assertSame([
			['id' => $sourcePhotos[0]->id, 'takenAt' => '2026-08-12T23:59:00', 'hidden' => false, 'stopId' => $this->ids['stop'], 'file' => 'day1-geotagged.jpg'],
			['id' => $sourcePhotos[1]->id, 'takenAt' => '2026-08-13T00:01:00', 'hidden' => false, 'stopId' => $sourcePhotos[1]->stopId, 'file' => 'day2-geotagged.jpg'],
			['id' => $sourcePhotos[2]->id, 'takenAt' => '2026-08-13T12:30:00', 'hidden' => true, 'stopId' => null, 'file' => 'day2-no-position.jpg'],
		], $this->targetTripPhotos());
		$this->assertNotNull($sourcePhotos[1]->stopId);
		$stop = Server::get(StopRepository::class)->findOwned($this->target->getUID(), $this->ids['stop']);
		$this->assertSame(['Reykjavik', $this->ids['placeWithCover'], 'confirmed'], [$stop?->name, $stop?->placeId, $stop?->match]);
		$this->assertSame($sourcePhotos[0]->id, Server::get(TripRepository::class)->findOwned($this->target->getUID(), $this->ids['trip'])?->coverPhotoId);
	}

	public function testATripPhotoWhoseFileIsMissingIsLeftOutAndSoIsItsCover(): void {
		$archive = $this->export();
		$this->copyFiles('Trips', 'Iceland');
		$this->deleteSource();
		$this->rootFolder->getUserFolder($this->target->getUID())->get('Iceland/day1-geotagged.jpg')->delete();

		$this->import($archive);
		$this->runLinkJobs();

		$this->assertSame(['day2-geotagged.jpg', 'day2-no-position.jpg'], array_column($this->targetTripPhotos(), 'file'));
		$this->assertNull(Server::get(TripRepository::class)->findOwned($this->target->getUID(), $this->ids['trip'])?->coverPhotoId);
	}

	/** @return list<array{string, mixed}> */
	public static function malformedTripPhotoFields(): array {
		return [
			['id', 'not-a-uuid'],
			['takenAt', '2026-08-12 23:59:00 and more'],
			['latitude', 91.5],
			['longitude', -180.5],
			['stopId', 'not-a-uuid'],
		];
	}

	#[DataProvider('malformedTripPhotoFields')]
	public function testAMalformedTripPhotoIsReportedBeforeAnythingIsWritten(string $field, mixed $value): void {
		$archive = $this->export();
		$this->copyFiles('Trips', 'Iceland');
		$this->deleteSource();
		$photos = json_decode($archive->files[ExportLayout::entities(EntityType::TripPhoto)], true);
		$photos[0][$field] = $value;
		$archive->files[ExportLayout::entities(EntityType::TripPhoto)] = json_encode($photos);

		try {
			$this->import($archive);
			$this->fail('The import must fail');
		} catch (UserMigrationException $e) {
			$this->assertStringContainsString('is malformed', $e->getMessage());
		}

		$this->assertSame([], Server::get(TripRepository::class)->findAllLive($this->target->getUID()));
	}

	public function testATripPhotoWhosePathIsNotAnImageIsLeftOut(): void {
		$archive = $this->export();
		$this->copyFiles('Trips', 'Iceland');
		$this->deleteSource();
		$this->rootFolder->getUserFolder($this->target->getUID())->get('Iceland')->newFile('notes.txt', 'not an image');
		$photos = json_decode($archive->files[ExportLayout::entities(EntityType::TripPhoto)], true);
		$photos[0][ExportLayout::PHOTO_PATH] = 'Iceland/notes.txt';
		$archive->files[ExportLayout::entities(EntityType::TripPhoto)] = json_encode($photos);

		$this->import($archive);
		$this->runLinkJobs();

		$this->assertCount(2, $this->targetTripPhotos());
	}

	public function testAnExportWithoutTripsIsStillImported(): void {
		$archive = $this->export();
		$this->deleteSource();
		$archive->setMigratorVersions([$this->migrator->getId() => 2]);
		unset($archive->files[ExportLayout::entities(EntityType::Trip)], $archive->files[ExportLayout::entities(EntityType::Stop)], $archive->files[ExportLayout::entities(EntityType::TripPhoto)]);

		$this->import($archive);
		$this->runLinkJobs();

		$this->assertCount(2, Server::get(PlaceRepository::class)->findAllLive($this->target->getUID()));
		$this->assertSame([], Server::get(TripRepository::class)->findAllLive($this->target->getUID()));
	}

	public function testANewerMigratorVersionCannotBeImported(): void {
		$archive = $this->export();
		$archive->setMigratorVersions([$this->migrator->getId() => $this->migrator->getVersion() + 1]);

		$this->assertFalse($this->migrator->canImport($archive));
	}

	public function testEveryEntityTypeIsExportedOrIntentionallyExcluded(): void {
		foreach (EntityType::cases() as $type) {
			$exported = in_array($type, ExportLayout::TYPES, true);
			$excluded = in_array($type, ExportLayout::EXCLUDED_TYPES, true);
			$this->assertTrue(
				$exported !== $excluded,
				'EntityType::' . $type->name . ' must be in either ExportLayout::TYPES or ExportLayout::EXCLUDED_TYPES',
			);
		}
	}

	public function testRoundTripPreservesChecklistsTemplatesBookingsExpensesAndAttachments(): void {
		$sizeBefore = $this->migrator->getEstimatedExportSize($this->source);
		$uid = $this->source->getUID();
		$sourceFolder = $this->rootFolder->getUserFolder($uid);
		$bookingFileId = $sourceFolder->newFolder('BookingDocs')->newFile('ticket.pdf', '%PDF-1.4 ticket')->getId();
		$expenseFileId = $sourceFolder->newFolder('ExpenseDocs')->newFile('receipt.pdf', '%PDF-1.4 receipt')->getId();

		$templateId = Uuid::v7();
		$itemId = Uuid::v7();
		$bookingId = Uuid::v7();
		$expenseId = Uuid::v7();

		$this->write($uid, EntityType::ChecklistTemplate->value, $templateId, [
			'name' => 'Winter pack',
			'items' => [['category' => 'Clothes', 'label' => 'Gloves', 'quantity' => 2]],
		]);
		$this->write($uid, EntityType::ChecklistItem->value, $itemId, [
			'tripId' => $this->ids['trip'],
			'category' => 'Gear',
			'label' => 'Headlamp',
			'quantity' => 1,
			'checked' => true,
			'position' => 0,
		]);
		$this->write($uid, EntityType::Booking->value, $bookingId, [
			'tripId' => $this->ids['trip'],
			'kind' => 'flight',
			'title' => 'FI529',
			'startDate' => '2026-08-12',
			'startTime' => '09:00',
			'confirmationCode' => 'ICE-42',
			'fileIds' => [$bookingFileId],
			'position' => 0,
		]);
		$this->write($uid, EntityType::Expense->value, $expenseId, [
			'tripId' => $this->ids['trip'],
			'category' => 'transport',
			'title' => 'Flight ticket',
			'amount' => 320.5,
			'currency' => 'EUR',
			'date' => '2026-08-12',
			'bookingId' => $bookingId,
			'fileIds' => [$expenseFileId],
			'position' => 0,
		]);
		$this->assertSame($sizeBefore + 8, $this->migrator->getEstimatedExportSize($this->source));

		$archive = $this->export();
		$this->copyFiles('Trips', 'Iceland', 'BookingDocs', 'ExpenseDocs');
		$this->deleteSource();

		$this->import($archive);

		// Before background link jobs run, bookings & expenses exist without fileIds.
		$targetUid = $this->target->getUID();
		$importedBooking = Server::get(TripBookingRepository::class)->findOwned($targetUid, $bookingId);
		$importedExpense = Server::get(TripExpenseRepository::class)->findOwned($targetUid, $expenseId);
		$this->assertNotNull($importedBooking);
		$this->assertNotNull($importedExpense);
		$this->assertSame([], $importedBooking->fileIds);
		$this->assertSame([], $importedExpense->fileIds);
		$this->assertSame($bookingId, $importedExpense->bookingId);

		// Add an attachment on the target before the background linker runs: the linker must
		// preserve it rather than replacing it.
		$existingFileId = $this->rootFolder->getUserFolder($targetUid)->newFile('extra.pdf', '%PDF-1.4 extra')->getId();
		$this->assertSame(
			'applied',
			$this->writer->apply($targetUid, new Mutation(EntityType::Booking->value, $bookingId, Mutation::UPSERT, $importedBooking->version, ['fileIds' => [$existingFileId]]))->status,
		);

		$this->runLinkJobs();

		$template = Server::get(ChecklistTemplateRepository::class)->findOwned($targetUid, $templateId);
		$item = Server::get(ChecklistItemRepository::class)->findOwned($targetUid, $itemId);
		$booking = Server::get(TripBookingRepository::class)->findOwned($targetUid, $bookingId);
		$expense = Server::get(TripExpenseRepository::class)->findOwned($targetUid, $expenseId);

		$this->assertSame('Winter pack', $template?->name);
		$this->assertSame([['category' => 'Clothes', 'label' => 'Gloves', 'quantity' => 2]], $template?->items);
		$this->assertSame('Headlamp', $item?->label);
		$this->assertTrue($item?->checked);
		$this->assertSame('ICE-42', $booking?->confirmationCode);
		$this->assertCount(2, $booking?->fileIds ?? [], 'Existing attachments must be preserved when imported attachments are linked');
		$this->assertSame($existingFileId, $booking->fileIds[0]);
		$this->assertSame('BookingDocs/ticket.pdf', Server::get(PhotoFiles::class)->relativePath($targetUid, $booking->fileIds[1]));
		$this->assertSame(320.5, $expense?->amount);
		$this->assertCount(1, $expense?->fileIds ?? []);
		$this->assertSame('ExpenseDocs/receipt.pdf', Server::get(PhotoFiles::class)->relativePath($targetUid, $expense->fileIds[0]));
	}

	public function testAnExportOfVersion3WithoutPlanningEntitiesIsStillImported(): void {
		$this->assertSame(4, ExportLayout::SCHEMA_VERSION);
		$archive = $this->export();
		$this->copyFiles('Trips', 'Iceland');
		$this->deleteSource();
		$archive->setMigratorVersions([$this->migrator->getId() => 3]);
		foreach ([EntityType::ChecklistTemplate, EntityType::ChecklistItem, EntityType::Booking, EntityType::Expense] as $v4Type) {
			unset($archive->files[ExportLayout::entities($v4Type)]);
		}

		$this->import($archive);
		$this->runLinkJobs();

		$targetUid = $this->target->getUID();
		$this->assertCount(2, Server::get(PlaceRepository::class)->findAllLive($targetUid));
		$this->assertCount(1, Server::get(TripRepository::class)->findAllLive($targetUid));
		$this->assertSame([], Server::get(TripBookingRepository::class)->findAllLive($targetUid));
	}

	public function testTripPhotoLinkerPreservesImmichLinkWithAndWithoutLocalFile(): void {
		$uid = $this->source->getUID();
		$repo = Server::get(TripPhotoRepository::class);
		$sourcePhotos = Server::get(TripPhotos::class)->ofTrip($uid, $this->ids['trip']);

		// Attach Immich external links to two local photos: one whose file arrives, one whose file is missing.
		$withFile = $sourcePhotos[0];
		$withFile->externalSource = TripPhoto::EXTERNAL_IMMICH;
		$withFile->externalId = 'immich-asset-with-file';
		$repo->update($withFile);

		$missingFile = $sourcePhotos[1];
		$missingFile->externalSource = TripPhoto::EXTERNAL_IMMICH;
		$missingFile->externalId = 'immich-asset-missing-file';
		$repo->update($missingFile);

		$archive = $this->export();
		$this->copyFiles('Trips', 'Iceland');
		$this->deleteSource();
		// Remove the second photo's local file in target Files before link jobs run.
		$this->rootFolder->getUserFolder($this->target->getUID())->get('Iceland/day2-geotagged.jpg')->delete();

		$this->import($archive);
		$this->runLinkJobs();

		$targetUid = $this->target->getUID();
		$restoredWithFile = $repo->findOwned($targetUid, $withFile->id);
		$this->assertNotNull($restoredWithFile);
		$this->assertNotNull($restoredWithFile->fileId);
		$this->assertSame(TripPhoto::EXTERNAL_IMMICH, $restoredWithFile->externalSource);
		$this->assertSame('immich-asset-with-file', $restoredWithFile->externalId);

		$restoredMissingFile = $repo->findOwned($targetUid, $missingFile->id);
		$this->assertNotNull($restoredMissingFile, 'Immich-linked photo whose local file is missing must not be discarded');
		$this->assertNull($restoredMissingFile->fileId);
		$this->assertSame(TripPhoto::EXTERNAL_IMMICH, $restoredMissingFile->externalSource);
		$this->assertSame('immich-asset-missing-file', $restoredMissingFile->externalId);
	}
}
