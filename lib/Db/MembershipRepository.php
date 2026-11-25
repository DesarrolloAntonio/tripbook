<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Db;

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
	 * The live membership of the pair. Tombstones are ignored: the pair index is not unique
	 * (see Version1000Date20261202000000), so a pair may have any number of tombstones.
	 */
	public function findLivePair(string $userId, string $placeId, string $collectionId): ?Membership {
		foreach ($this->findBy(['userId' => $userId, 'placeId' => $placeId, 'collectionId' => $collectionId]) as $membership) {
			if (!$membership->deleted) {
				return $membership;
			}
		}
		return null;
	}
}
