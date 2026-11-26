<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Service;

use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Service\PhotoService;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\PullService;
use OCA\Tripbook\Sync\VersionClock;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class PhotoServiceTest extends TestCase {
	private const array TABLES = ['tripbook_memberships', 'tripbook_collections', 'tripbook_photos', 'tripbook_places', 'tripbook_travel', 'tripbook_users'];

	private IDBConnection $connection;
	private EntityWriter $writer;
	private PhotoService $service;
	private PhotoRepository $photos;
	private PlaceRepository $places;
	private IRootFolder $rootFolder;
	private string $userId;
	private string $otherUserId;

	protected function setUp(): void {
		// Like the server's own TestCase: deleting users in this process (other tests' tearDown)
		// leaves a filesystem setup behind in which new users get no trash-bin storage wrapper.
		\OC_Util::tearDownFS();
		$this->connection = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$this->service = Server::get(PhotoService::class);
		$this->photos = Server::get(PhotoRepository::class);
		$this->places = Server::get(PlaceRepository::class);
		$this->rootFolder = Server::get(IRootFolder::class);
		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'photo-' . $suffix;
		$this->otherUserId = 'photo-other-' . $suffix;
		$users = Server::get(IUserManager::class);
		$users->createUser($this->userId, 'Pw-' . bin2hex(random_bytes(16)));
		$users->createUser($this->otherUserId, 'Pw-' . bin2hex(random_bytes(16)));
	}

	protected function tearDown(): void {
		while ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		// Pending after-commit work must not leak into the next test.
		Server::get(AfterCommit::class)->discardSince(0);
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

	private function uuid(): string {
		$hex = bin2hex(random_bytes(16));
		$hex[12] = '7';
		$hex[16] = dechex(8 | (hexdec($hex[16]) & 3));
		return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
	}

	/** @param array<string, mixed> $fields */
	private function upsert(string $type, string $id, array $fields, ?string $userId = null): ApplyResult {
		return $this->writer->apply($userId ?? $this->userId, new Mutation($type, $id, 'upsert', null, $fields));
	}

	/** Upsert of an existing row by a client that has seen everything (no conflicts). */
	private function update(string $type, string $id, array $fields): ApplyResult {
		$seen = Server::get(VersionClock::class)->current($this->userId);
		return $this->writer->apply($this->userId, new Mutation($type, $id, 'upsert', $seen, $fields));
	}

	private function delete(string $type, string $id, ?string $userId = null): ApplyResult {
		return $this->writer->apply($userId ?? $this->userId, new Mutation($type, $id, 'delete', null, []));
	}

	private function place(?string $userId = null): string {
		$id = $this->uuid();
		$this->assertSame('applied', $this->upsert('place', $id, ['name' => 'P'], $userId)->status);
		return $id;
	}

	private function photo(string $placeId, ?string $userId = null): string {
		$id = $this->uuid();
		$result = $this->upsert('photo', $id, ['placeId' => $placeId], $userId);
		$this->assertSame('applied', $result->status, json_encode($result->server) ?: '');
		return $id;
	}

	/** A tiny real image, different bytes per colour. */
	private static function image(string $type, int $rgb, int $size = 8): string {
		$image = imagecreatetruecolor($size, $size);
		imagefill($image, 0, 0, $rgb);
		ob_start();
		$type === 'png' ? imagepng($image) : imagejpeg($image);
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

	private function userFolder(?string $userId = null): Folder {
		return $this->rootFolder->getUserFolder($userId ?? $this->userId);
	}

	/** @return list<string> names in the user's trash bin (files_trashbin appends .d<timestamp>) */
	private function trashNames(): array {
		$this->userFolder(); // sets up the user's filesystem
		try {
			$trash = $this->rootFolder->get('/' . $this->userId . '/files_trashbin/files');
		} catch (\OCP\Files\NotFoundException) {
			return [];
		}
		$this->assertInstanceOf(Folder::class, $trash);
		return array_map(static fn (\OCP\Files\Node $node): string => $node->getName(), $trash->getDirectoryListing());
	}

	public function testUploadStoresFileAndSetsFileId(): void {
		$placeId = $this->place();
		$photoId = $this->photo($placeId);
		$before = $this->photos->findOwned($this->userId, $photoId);
		$this->assertNotNull($before);
		$this->assertNull($before->fileId);

		$bytes = self::image('png', 0xff0000);
		$photo = $this->service->storeContent($this->userId, $photoId, 'image/png', self::stream($bytes));

		$this->assertNotNull($photo->fileId);
		$this->assertSame('image/png', $photo->mime);
		$this->assertGreaterThan($before->version, $photo->version);

		$file = $this->userFolder()->get('Tripbook/' . $placeId . '/' . $photoId . '.png');
		$this->assertInstanceOf(File::class, $file);
		$this->assertSame($photo->fileId, $file->getId());
		$this->assertSame($bytes, $file->getContent());

		$nomedia = $this->userFolder()->get('Tripbook/.nomedia');
		$this->assertInstanceOf(File::class, $nomedia);
		$this->assertSame(0, $nomedia->getSize(), 'Photos only honours an empty .nomedia');

		$stored = $this->photos->findOwned($this->userId, $photoId);
		$this->assertNotNull($stored);
		$this->assertSame($photo->fileId, $stored->fileId);
		$this->assertSame($photo->version, $stored->version);
		$place = $this->places->findOwned($this->userId, $placeId);
		$this->assertNotNull($place);
		$this->assertSame($photo->version, $place->version, 'upload stamps the place');

		$serialized = $this->service->toArray($stored);
		$this->assertSame($photo->fileId, $serialized['fileId']);
		$this->assertSame('image/png', $serialized['mime']);
	}

	public function testReuploadReplacesFile(): void {
		$placeId = $this->place();
		$photoId = $this->photo($placeId);

		$first = $this->service->storeContent($this->userId, $photoId, 'image/png', self::stream(self::image('png', 0xff0000)));
		$secondBytes = self::image('png', 0x00ff00, 16);
		$second = $this->service->storeContent($this->userId, $photoId, 'image/png', self::stream($secondBytes));

		$this->assertSame($first->fileId, $second->fileId, 'same file, new content');
		$this->assertGreaterThan($first->version, $second->version);
		$folder = $this->userFolder()->get('Tripbook/' . $placeId);
		$this->assertInstanceOf(Folder::class, $folder);
		$this->assertCount(1, $folder->getDirectoryListing());
		$file = $folder->get($photoId . '.png');
		$this->assertInstanceOf(File::class, $file);
		$this->assertSame($secondBytes, $file->getContent());

		// Another format: new file name, the old file goes to the trash.
		$jpegBytes = self::image('jpeg', 0x0000ff);
		$third = $this->service->storeContent($this->userId, $photoId, 'image/jpeg', self::stream($jpegBytes));
		$this->assertNotSame($first->fileId, $third->fileId);
		$this->assertSame('image/jpeg', $third->mime);
		$names = array_map(static fn (\OCP\Files\Node $n): string => $n->getName(), $folder->getDirectoryListing());
		$this->assertSame([$photoId . '.jpg'], $names);
		$this->assertNull($this->userFolder()->getFirstNodeById((int)$first->fileId));
	}

	public function testUploadToOthersPhotoIs404(): void {
		$otherPhoto = $this->photo($this->place($this->otherUserId), $this->otherUserId);
		$deletedPhoto = $this->photo($this->place());
		$this->delete('photo', $deletedPhoto);

		foreach ([$otherPhoto, $this->uuid(), $deletedPhoto, 'not-a-uuid'] as $id) {
			try {
				$this->service->storeContent($this->userId, $id, 'image/png', self::stream(self::image('png', 0)));
				$this->fail('expected NotFound for ' . $id);
			} catch (NotFound) {
			}
			try {
				$this->service->preview($this->userId, $id, 64, 64);
				$this->fail('expected NotFound preview for ' . $id);
			} catch (NotFound) {
			}
		}

		$other = $this->photos->findOwned($this->otherUserId, $otherPhoto);
		$this->assertNotNull($other);
		$this->assertNull($other->fileId);
		$this->assertFalse($this->userFolder()->nodeExists('Tripbook/' . $otherPhoto . '.png'));
	}

	public function testCoverMustBelongToSamePlace(): void {
		$placeA = $this->place();
		$placeB = $this->place();
		$photoA = $this->photo($placeA);
		$photoB = $this->photo($placeB);
		$otherPhoto = $this->photo($this->place($this->otherUserId), $this->otherUserId);
		$deleted = $this->photo($placeA);
		$this->delete('photo', $deleted);

		foreach ([$photoB, $otherPhoto, $this->uuid(), $deleted, 'nope', 5] as $cover) {
			$result = $this->upsert('place', $placeA, ['coverPhotoId' => $cover]);
			$this->assertSame('rejected', $result->status, (string)json_encode($cover));
			$this->assertSame('validation', $result->reason);
			$this->assertArrayHasKey('coverPhotoId', (array)($result->server['errors'] ?? []));
		}

		$set = $this->update('place', $placeA, ['coverPhotoId' => $photoA]);
		$this->assertSame('applied', $set->status);
		$this->assertSame($photoA, $set->server['coverPhotoId'] ?? null);

		// Deleting the cover photo clears the cover in the same version.
		$removed = $this->delete('photo', $photoA);
		$this->assertSame('applied', $removed->status);
		$place = $this->places->findOwned($this->userId, $placeA);
		$this->assertNotNull($place);
		$this->assertNull($place->coverPhotoId);
		$this->assertSame($removed->version, $place->version);
		$this->assertSame($removed->version, $place->fieldVersions['coverPhotoId'] ?? null);

		$this->assertSame('applied', $this->update('place', $placeB, ['coverPhotoId' => $photoB])->status);
		$this->assertSame('applied', $this->update('place', $placeB, ['coverPhotoId' => null])->status);
	}

	public function testPhotoChangeBumpsPlaceVersion(): void {
		$placeId = $this->place();
		$placeBefore = $this->places->findOwned($this->userId, $placeId);
		$this->assertNotNull($placeBefore);
		$fieldVersions = $placeBefore->fieldVersions;

		$photoId = $this->uuid();
		$created = $this->upsert('photo', $photoId, ['placeId' => $placeId, 'caption' => 'Vista', 'position' => 2]);
		$this->assertSame('applied', $created->status);
		$this->assertSame(2, $created->server['position'] ?? null);
		$this->assertSame($created->version, $this->places->findOwned($this->userId, $placeId)?->version);

		$updated = $this->update('photo', $photoId, ['caption' => null]);
		$this->assertSame('applied', $updated->status);
		$this->assertGreaterThan((int)$created->version, (int)$updated->version);
		$this->assertSame($updated->version, $this->places->findOwned($this->userId, $placeId)?->version);

		$removed = $this->delete('photo', $photoId);
		$place = $this->places->findOwned($this->userId, $placeId);
		$this->assertNotNull($place);
		$this->assertSame($removed->version, $place->version);
		$this->assertSame($fieldVersions, $place->fieldVersions, 'photo changes touch no place field');

		// The place reappears in pull at that version.
		$page = Server::get(PullService::class)->pull($this->userId, (int)$updated->version);
		$this->assertSame([$placeId], array_column($page['changes']['places'], 'id'));
		$this->assertSame([$photoId], $page['deleted']['photos']);

		// Photo rules.
		$p = $this->uuid();
		$this->assertSame('validation', $this->upsert('photo', $p, [])->reason, 'placeId required');
		$this->assertSame('validation', $this->upsert('photo', $p, ['placeId' => $placeId, 'fileId' => 5])->reason);
		$this->assertSame('validation', $this->upsert('photo', $p, ['placeId' => $placeId, 'mime' => 'image/png'])->reason);
		$this->assertSame('validation', $this->upsert('photo', $p, ['placeId' => $placeId, 'position' => -1])->reason);
		$this->assertSame('validation', $this->upsert('photo', $p, ['placeId' => $placeId, 'position' => '1'])->reason);
		$this->assertSame('validation', $this->upsert('photo', $p, ['placeId' => $placeId, 'caption' => str_repeat('a', 513)])->reason);
		$this->assertSame('not_found', $this->upsert('photo', $p, ['placeId' => $this->place($this->otherUserId)])->reason);
		$this->assertSame('not_found', $this->upsert('photo', $p, ['placeId' => $this->uuid()])->reason);
		$deadPlace = $this->place();
		$this->delete('place', $deadPlace);
		$this->assertSame('not_found', $this->upsert('photo', $p, ['placeId' => $deadPlace])->reason);

		$live = $this->photo($placeId);
		$this->assertSame('validation', $this->upsert('photo', $live, ['placeId' => $this->place()])->reason, 'placeId immutable');
		$this->assertSame('applied', $this->update('photo', $live, ['placeId' => $placeId, 'caption' => str_repeat('a', 512)])->status);
	}

	public function testDeletingPlaceTombstonesPhotosAndTrashesFiles(): void {
		$placeId = $this->place();
		$photoIds = [$this->photo($placeId), $this->photo($placeId)];
		$fileIds = [];
		foreach ($photoIds as $i => $photoId) {
			$fileIds[] = (int)$this->service->storeContent($this->userId, $photoId, 'image/png', self::stream(self::image('png', 0x111111 * ($i + 1))))->fileId;
		}
		$keep = $this->photo($this->place());
		$keptFile = $this->service->storeContent($this->userId, $keep, 'image/png', self::stream(self::image('png', 0x222222)))->fileId;

		$result = $this->delete('place', $placeId);
		$this->assertSame('applied', $result->status);
		$this->assertFalse($this->connection->inTransaction());

		foreach ($photoIds as $i => $photoId) {
			$photo = $this->photos->findOwned($this->userId, $photoId);
			$this->assertNotNull($photo);
			$this->assertTrue($photo->deleted);
			$this->assertSame($result->version, $photo->version);
			$this->assertNull($this->userFolder()->getFirstNodeById($fileIds[$i]), 'file removed from Files');
		}
		$trash = $this->trashNames();
		foreach ($photoIds as $photoId) {
			$matches = array_filter($trash, static fn (string $name): bool => str_starts_with($name, $photoId . '.png.d'));
			$this->assertCount(1, $matches, 'file is in the trash bin: ' . implode(', ', $trash));
		}
		$this->assertNotNull($this->userFolder()->getFirstNodeById((int)$keptFile), 'other places keep their files');
		$this->assertFalse($this->photos->findOwned($this->userId, $keep)?->deleted ?? true);
	}

	/** A caller's transaction around the writer: files are only touched after its commit. */
	public function testDeleteInsideRolledBackTransactionKeepsFile(): void {
		$afterCommit = Server::get(AfterCommit::class);
		$placeId = $this->place();
		$photoId = $this->photo($placeId);
		$fileId = (int)$this->service->storeContent($this->userId, $photoId, 'image/png', self::stream(self::image('png', 0x123456)))->fileId;

		$mark = $afterCommit->mark();
		$this->connection->beginTransaction();
		$this->assertSame('applied', $this->delete('place', $placeId)->status);
		$this->assertNotNull($this->userFolder()->getFirstNodeById($fileId), 'nothing trashed before the outer commit');
		$this->connection->rollBack();
		$afterCommit->discardSince($mark);
		$afterCommit->run();

		$this->assertNotNull($this->userFolder()->getFirstNodeById($fileId));
		$this->assertFalse($this->photos->findOwned($this->userId, $photoId)?->deleted ?? true);
	}

	public function testFileDeletedInFilesAppearsAsMissing(): void {
		$placeId = $this->place();
		$photoId = $this->photo($placeId);
		$photo = $this->service->storeContent($this->userId, $photoId, 'image/png', self::stream(self::image('png', 0xabcdef)));
		$this->assertNotNull($photo->fileId);
		$this->assertNotNull($this->service->preview($this->userId, $photoId, 64, 64));

		$node = $this->userFolder()->getFirstNodeById($photo->fileId);
		$this->assertNotNull($node);
		$node->delete();

		$stored = $this->photos->findOwned($this->userId, $photoId);
		$this->assertNotNull($stored);
		$this->assertSame($photo->fileId, $stored->fileId, 'the row keeps the id');
		$this->assertNull($this->service->toArray($stored)['fileId']);

		$page = Server::get(PullService::class)->pull($this->userId, 0);
		$rows = array_values(array_filter($page['changes']['photos'], static fn (array $row): bool => $row['id'] === $photoId));
		$this->assertCount(1, $rows);
		$this->assertNull($rows[0]['fileId']);

		$this->expectException(NotFound::class);
		$this->service->preview($this->userId, $photoId, 64, 64);
	}
}
