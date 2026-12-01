<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\Category;
use OCA\Tripbook\Db\Collection;
use OCA\Tripbook\Db\Membership;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Service\PhotoFiles;

/**
 * Photo side effects, all in the writer's transaction and with the mutation's version:
 *
 * - any photo write (and content upload, see PhotoService) stamps its place, without
 *   touching the place's field versions, so the place reappears in pull ("ETag" of the
 *   place covers its photos);
 * - deleting a photo stamps its place and clears the place's cover if it was this photo;
 * - deleting a place tombstones its live photos.
 *
 * Files of deleted photos go to the trash bin after the commit (PhotoFiles::trashAfterCommit).
 */
final class PhotoCascade implements DeleteCascade, WriteHook {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PhotoRepository $photos,
		private readonly PlaceRepository $places,
		private readonly PhotoFiles $files,
		private readonly RowStamper $stamper,
	) {
	}

	#[\Override]
	public function afterWrite(string $userId, Place|Collection|Membership|Photo|Category $row, int $version, array $changed): void {
		if ($row instanceof Photo) {
			$this->stampPlace($userId, $row->placeId, $version, null);
		}
	}

	#[\Override]
	public function afterDelete(string $userId, Place|Collection|Membership|Photo|Category $deleted, int $version): void {
		if ($deleted instanceof Photo) {
			$this->stampPlace($userId, $deleted->placeId, $version, $deleted->id);
			$this->files->trashAfterCommit($userId, $deleted->fileId === null ? [] : [$deleted->fileId]);
			return;
		}
		if (!$deleted instanceof Place) {
			return;
		}
		$fileIds = [];
		foreach ($this->photos->findByPlace($userId, $deleted->id) as $photo) {
			if ($photo->deleted) {
				continue;
			}
			$photo->deleted = true;
			$this->stamper->stamp($photo, $version);
			$this->photos->update($photo);
			if ($photo->fileId !== null) {
				$fileIds[] = $photo->fileId;
			}
		}
		$this->files->trashAfterCommit($userId, $fileIds);
	}

	/** Stamps a live place with $version; clears its cover if it is $removedPhotoId. */
	private function stampPlace(string $userId, string $placeId, int $version, ?string $removedPhotoId): void {
		$place = $this->places->findOwned($userId, $placeId);
		if ($place === null || $place->deleted) {
			return;
		}
		$changed = [];
		if ($removedPhotoId !== null && $place->coverPhotoId === $removedPhotoId) {
			$place->coverPhotoId = null;
			$changed[] = 'coverPhotoId';
		}
		$this->stamper->stamp($place, $version, $changed);
		$this->places->update($place);
	}
}
