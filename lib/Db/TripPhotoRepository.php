<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

/**
 * @template-extends SyncRepository<TripPhoto>
 */
final class TripPhotoRepository extends SyncRepository {
	public const string entityClass = TripPhoto::class;

	/** @return list<TripPhoto> the trip's live photos (hidden ones included), ordered by id */
	public function findLiveByTrip(string $userId, string $tripId): array {
		return array_values(array_filter(
			iterator_to_array($this->findBy(['userId' => $userId, 'tripId' => $tripId], ['id' => \SortDirection::Ascending]), false),
			static fn (TripPhoto $photo): bool => !$photo->deleted,
		));
	}
}
