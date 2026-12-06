<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

/**
 * @template-extends SyncRepository<Stop>
 */
final class StopRepository extends SyncRepository {
	public const string entityClass = Stop::class;

	/** @return list<Stop> the trip's live stops, ordered by id */
	public function findLiveByTrip(string $userId, string $tripId): array {
		return array_values(array_filter(
			iterator_to_array($this->findBy(['userId' => $userId, 'tripId' => $tripId], ['id' => \SortDirection::Ascending]), false),
			static fn (Stop $stop): bool => !$stop->deleted,
		));
	}
}
