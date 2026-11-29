<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Sync\PhotoCascade;
use OCA\Tripbook\Sync\RowStamper;
use OCA\Tripbook\Sync\VersionClock;
use OCP\Files\File;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\IDBConnection;
use OCP\IPreview;

/**
 * Photo content: upload into the user's Files and previews.
 *
 * Photo rows (placeId, position, caption) are written through EntityWriter like any
 * entity; fileId and mime are server-managed and only set here. An upload writes the file
 * first, outside any transaction, then records it in a transaction of its own (new
 * version for the photo and its place); if that fails, a file created by this upload is
 * removed again.
 */
final class PhotoService {
	public const int MAX_BYTES = 25 * 1024 * 1024;
	public const int DEFAULT_PREVIEW_SIZE = 512;
	public const int MAX_PREVIEW_SIZE = 2048;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly VersionClock $clock,
		private readonly RowStamper $stamper,
		private readonly PhotoRepository $photos,
		private readonly PhotoCascade $cascade,
		private readonly PhotoFiles $files,
		private readonly IPreview $preview,
		private readonly PlaceReferenceCache $previews,
	) {
	}

	/**
	 * Stores the content of a photo in `<photo_folder>/<placeId>/<photoId>.<ext>`. Uploading
	 * again replaces the content of the same file (a different type replaces the file, the
	 * old one goes to the trash bin). Every upload gives the photo and its place a new version.
	 *
	 * @param resource $stream content, at most MAX_BYTES (enforced by the caller); Files closes it
	 * @throws NotFound unknown, deleted or other user's photo
	 * @throws \InvalidArgumentException unsupported mime type (see PhotoFiles::EXTENSIONS)
	 * @throws \LogicException when called inside a transaction
	 */
	public function storeContent(string $userId, string $photoId, string $mime, $stream): Photo {
		if ($this->connection->inTransaction()) {
			throw new \LogicException('PhotoService::storeContent() writes files and cannot run inside a transaction');
		}
		if (!isset(PhotoFiles::EXTENSIONS[$mime])) {
			throw new \InvalidArgumentException('Unsupported photo type ' . $mime);
		}
		$photo = $this->find($userId, $photoId);

		[$file, $created] = $this->files->store($userId, $photo->placeId, $photo->id, $mime, $stream);

		try {
			[$photo, $previousFileId] = $this->recordFile($userId, $photoId, $file->getId(), $mime);
		} catch (\Throwable $e) {
			if ($created) {
				$this->files->trash($userId, $file->getId());
			}
			throw $e;
		}
		$this->afterRecorded($userId, $photo, $previousFileId);
		return $photo;
	}

	/**
	 * Makes a file that already exists in the user's Files the content of a photo (the file
	 * stays where it is, e.g. after a user migration). Gives the photo and its place a new version.
	 *
	 * @throws NotFound unknown, deleted or other user's photo
	 * @throws \InvalidArgumentException unsupported mime type (see PhotoFiles::EXTENSIONS)
	 * @throws \LogicException when called inside a transaction
	 */
	public function attachFile(string $userId, string $photoId, File $file): void {
		if ($this->connection->inTransaction()) {
			throw new \LogicException('PhotoService::attachFile() cannot run inside a transaction');
		}
		$mime = $file->getMimeType();
		if (!isset(PhotoFiles::EXTENSIONS[$mime])) {
			throw new \InvalidArgumentException('Unsupported photo type ' . $mime);
		}
		[$photo, $previousFileId] = $this->recordFile($userId, $photoId, $file->getId(), $mime);
		$this->afterRecorded($userId, $photo, $previousFileId);
	}

	/**
	 * Records the file of a photo in a transaction of its own.
	 *
	 * @return array{Photo, ?int} the photo and the file id it had before
	 * @throws NotFound
	 */
	private function recordFile(string $userId, string $photoId, int $fileId, string $mime): array {
		$this->connection->beginTransaction();
		try {
			$version = $this->clock->next($userId);
			// Re-read under the user lock: the photo may have been deleted meanwhile.
			$photo = $this->find($userId, $photoId);
			$previousFileId = $photo->fileId;
			$photo->fileId = $fileId;
			$photo->mime = $mime;
			$this->stamper->stamp($photo, $version, ['fileId', 'mime']);
			$this->photos->update($photo);
			$this->cascade->afterWrite($userId, $photo, $version, ['fileId', 'mime']);
			$this->connection->commit();
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			throw $e;
		}
		return [$photo, $previousFileId];
	}

	private function afterRecorded(string $userId, Photo $photo, ?int $previousFileId): void {
		if ($previousFileId !== null && $previousFileId !== $photo->fileId) {
			$this->files->trash($userId, $previousFileId);
		}
		// A cover only shows in the previews of its place once it has content.
		$this->previews->invalidate($photo->placeId);
	}

	/**
	 * A preview of the photo's file, at most $width x $height (aspect ratio kept).
	 *
	 * @throws NotFound unknown, deleted or other user's photo, no file, or no preview possible
	 */
	public function preview(string $userId, string $photoId, int $width, int $height): ISimpleFile {
		$photo = $this->find($userId, $photoId);
		$file = $this->files->find($userId, $photo->fileId);
		if ($file === null) {
			throw new NotFound('Photo ' . $photoId . ' has no file');
		}
		try {
			return $this->preview->getPreview($file, $width, $height, false, IPreview::MODE_FILL);
		} catch (NotFoundException $e) {
			throw new NotFound('No preview for photo ' . $photoId, 0, $e);
		}
	}

	/**
	 * API array of a photo (fileId null when the file is gone from Files).
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(Photo $photo): array {
		return $this->files->toArray($photo);
	}

	/** @throws NotFound unknown, deleted or other user's photo */
	public function find(string $userId, string $photoId): Photo {
		$photo = $this->photos->findOwned($userId, $photoId);
		if ($photo === null || $photo->deleted) {
			throw new NotFound('Photo ' . $photoId . ' not found');
		}
		return $photo;
	}
}
