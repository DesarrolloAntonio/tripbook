<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

/**
 * @template-extends SyncRepository<Photo>
 *
 */
final class PhotoRepository extends SyncRepository {
	public const string entityClass = Photo::class;

	/**
	 * @return list<Photo> ordered by position ASC (then id), tombstones included
	 */
	public function findByPlace(string $userId, string $placeId): array {
		return iterator_to_array($this->findBy(
			['userId' => $userId, 'placeId' => $placeId],
			['position' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending],
		), false);
	}

	/** Whether a live photo of the user other than $photoId shows this file. */
	public function isFileOfAnotherPhoto(string $userId, int $fileId, string $photoId): bool {
		foreach ($this->findBy(['userId' => $userId, 'fileId' => $fileId]) as $photo) {
			if (!$photo->deleted && $photo->id !== $photoId) {
				return true;
			}
		}
		return false;
	}

	/** @return list<Photo> ordered by position ASC (then id) */
	public function findLiveByPlace(string $userId, string $placeId): array {
		return array_values(array_filter(
			$this->findByPlace($userId, $placeId),
			static fn (Photo $photo): bool => !$photo->deleted,
		));
	}
}
