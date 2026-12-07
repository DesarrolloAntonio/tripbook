<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\Db\DoesNotExistException;

/**
 * @template-extends AssignedIdRepository<TripShare>
 */
final class TripShareRepository extends AssignedIdRepository {
	public const string entityClass = TripShare::class;

	public function findOwned(string $userId, string $tripId): ?TripShare {
		try {
			return $this->findOneBy(['tripId' => $tripId, 'userId' => $userId]);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	public function findByToken(string $token): ?TripShare {
		try {
			return $this->findOneBy(['token' => $token]);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	public function deleteByTrip(string $userId, string $tripId): void {
		$share = $this->findOwned($userId, $tripId);
		if ($share !== null) {
			$this->delete($share);
		}
	}

	/**
	 * Ids of the user's trips that currently have an active public share.
	 *
	 * @return array<string, true> keyed by trip id
	 */
	public function sharedTripIds(string $userId): array {
		$ids = [];
		foreach ($this->findBy(['userId' => $userId]) as $share) {
			$ids[$share->tripId] = true;
		}
		return $ids;
	}
}
