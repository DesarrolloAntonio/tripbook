<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Db;

use OCP\AppFramework\ORM\Repository;

/**
 * @template-extends Repository<Travel>
 */
final class TravelRepository extends Repository {
	use ChangedKeys;

	public const string entityClass = Travel::class;

	/**
	 * Keys (version, placeId as id) of the user's travel rows after ($afterVersion, $afterPlaceId)
	 * with version <= $upTo. See ChangedKeys::changedKeys().
	 *
	 * @return list<array{version: int, id: string}>
	 */
	public function findChangedKeys(string $userId, int $afterVersion, ?string $afterPlaceId, int $upTo, int $limit): array {
		return $this->changedKeys('place_id', $userId, $afterVersion, $afterPlaceId, $upTo, $limit);
	}

	/**
	 * Travel rows of the user for the given places, keyed by placeId. IN lists of at most
	 * MAX_BATCH.
	 *
	 * @param list<string> $placeIds
	 * @return array<string, Travel>
	 */
	public function findByPlaceIds(string $userId, array $placeIds): array {
		$byPlace = [];
		foreach (array_chunk(array_values(array_unique($placeIds)), self::MAX_BATCH) as $chunk) {
			foreach ($this->findBy(['userId' => $userId, 'placeId' => $chunk]) as $travel) {
				$byPlace[$travel->placeId] = $travel;
			}
		}
		return $byPlace;
	}
}
