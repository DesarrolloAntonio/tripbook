<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Exception\NotFound;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\IPreview;

/**
 * Reading the photos of a trip: in the order they were taken, and their previews, made from
 * the referenced files (gone when the user deleted or moved the file out of reach).
 */
final class TripPhotos {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripPhotoRepository $photos,
		private readonly IRootFolder $rootFolder,
		private readonly IPreview $preview,
		private readonly ImmichPreviewCache $immichPreviews,
	) {
	}

	/** @return list<TripPhoto> live photos (hidden ones included) by when they were taken, undated last */
	public function ofTrip(string $userId, string $tripId): array {
		return self::inTheOrderTaken($this->photos->findLiveByTrip($userId, $tripId));
	}

	/**
	 * @param list<TripPhoto> $photos
	 * @return list<TripPhoto> by when they were taken, undated last
	 */
	public static function inTheOrderTaken(array $photos): array {
		usort($photos, static fn (TripPhoto $a, TripPhoto $b): int => [$a->takenAt === null, $a->takenAt, $a->id] <=> [$b->takenAt === null, $b->takenAt, $b->id]);
		return $photos;
	}

	/** @throws NotFound unknown, deleted or other user's photo, file gone, or no preview */
	public function preview(string $userId, string $photoId, int $width, int $height, bool $crop = false): ISimpleFile {
		$photo = $this->findLiveOwned($userId, $photoId);
		if ($photo->fileId !== null) {
			try {
				$file = $this->fileOf($userId, $photo);
				if ($this->preview->isAvailable($file)) {
					return $this->preview->getPreview($file, $width, $height, $crop, $crop ? IPreview::MODE_COVER : IPreview::MODE_FILL);
				}
			} catch (NotFound|NotFoundException|NotPermittedException) {
				// Fall through to external source when the local file is missing or unpreviewable.
			}
		}
		if ($photo->externalSource === TripPhoto::EXTERNAL_IMMICH && $photo->externalId !== null) {
			return $this->immichPreviews->getOrFetch($userId, $photo->externalId, $width, $height);
		}
		throw new NotFound('No preview for trip photo ' . $photoId);
	}

	/**
	 * The file in the user's Files that the photo shows.
	 *
	 * @throws NotFound unknown, deleted or other user's photo, external photo, or its file is gone
	 */
	public function file(string $userId, string $photoId): File {
		return $this->fileOf($userId, $this->findLiveOwned($userId, $photoId));
	}

	/** @throws NotFound unknown, deleted or other user's photo */
	public function findLiveOwned(string $userId, string $photoId): TripPhoto {
		$photo = $this->photos->findOwned($userId, $photoId);
		if ($photo === null || $photo->deleted) {
			throw new NotFound('Trip photo ' . $photoId . ' not found');
		}
		return $photo;
	}

	/** @throws NotFound */
	private function fileOf(string $userId, TripPhoto $photo): File {
		if ($photo->fileId === null) {
			throw new NotFound('Trip photo ' . $photo->id . ' has no file in Files');
		}
		try {
			$file = $this->rootFolder->getUserFolder($userId)->getFirstNodeById($photo->fileId);
		} catch (NotFoundException|NotPermittedException $e) {
			throw new NotFound('The file of trip photo ' . $photo->id . ' cannot be reached', 0, $e);
		}
		return $file instanceof File ? $file : throw new NotFound('Trip photo ' . $photo->id . ' has no file');
	}
}
