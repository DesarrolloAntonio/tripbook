<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Db;

use OCP\AppFramework\Db\DoesNotExistException;

/**
 * @template-extends SyncRepository<Membership>
 *
 * @psalm-suppress UnusedClass used by later tasks
 */
final class MembershipRepository extends SyncRepository {
	public const string entityClass = Membership::class;

	/**
	 * @return list<Membership> tombstones included
	 */
	public function findByPlace(string $userId, string $placeId): array {
		return iterator_to_array($this->findBy(['userId' => $userId, 'placeId' => $placeId]), false);
	}

	/**
	 * @return list<Membership> tombstones included
	 */
	public function findByCollection(string $userId, string $collectionId): array {
		return iterator_to_array($this->findBy(['userId' => $userId, 'collectionId' => $collectionId]), false);
	}

	/**
	 * Tombstones included (the unique index covers them too).
	 */
	public function findPair(string $userId, string $placeId, string $collectionId): ?Membership {
		try {
			return $this->findOneBy(['userId' => $userId, 'placeId' => $placeId, 'collectionId' => $collectionId]);
		} catch (DoesNotExistException) {
			return null;
		}
	}
}
