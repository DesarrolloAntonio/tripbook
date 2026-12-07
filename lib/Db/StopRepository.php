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
		return $this->findLiveBy(['userId' => $userId, 'tripId' => $tripId]);
	}

	/** @return list<Stop> the live stops linked to the place (confirmed or rejected), ordered by id */
	public function findLiveByPlace(string $userId, string $placeId): array {
		return $this->findLiveBy(['userId' => $userId, 'placeId' => $placeId]);
	}

	/**
	 * @param array<string, string> $criteria
	 * @return list<Stop>
	 */
	private function findLiveBy(array $criteria): array {
		return array_values(array_filter(
			iterator_to_array($this->findBy($criteria, ['id' => \SortDirection::Ascending]), false),
			static fn (Stop $stop): bool => !$stop->deleted,
		));
	}
}
