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
	 * @psalm-suppress PossiblyUnusedMethod used by later tasks
	 */
	public function findByPlace(string $userId, string $placeId): array {
		return iterator_to_array($this->findBy(
			['userId' => $userId, 'placeId' => $placeId],
			['position' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending],
		), false);
	}
}
