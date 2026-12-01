<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\Category;
use OCA\Tripbook\Db\Collection;
use OCA\Tripbook\Db\CollectionRepository;
use OCA\Tripbook\Db\Membership;
use OCA\Tripbook\Db\MembershipRepository;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\PlaceRepository;

/**
 * New memberships must link a live place and a live collection of the user (anything else,
 * other users' ids included, is "not found"), and a pair can only be live once.
 * Same-user writers are serialized by the version clock, so the check cannot race.
 */
final class MembershipGuard implements MutationGuard {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PlaceRepository $places,
		private readonly CollectionRepository $collections,
		private readonly MembershipRepository $memberships,
	) {
	}

	#[\Override]
	public function check(string $userId, string $id, array $fields, Place|Collection|Membership|Photo|Category|null $current): ?ApplyResult {
		if ($current !== null) {
			return null; // existing memberships are immutable; the validator already checked
		}
		$placeId = (string)($fields['placeId'] ?? '');
		$collectionId = (string)($fields['collectionId'] ?? '');

		$place = $this->places->findOwned($userId, $placeId);
		$collection = $this->collections->findOwned($userId, $collectionId);
		if ($place === null || $place->deleted || $collection === null || $collection->deleted) {
			return ApplyResult::rejected(ApplyResult::REASON_NOT_FOUND);
		}

		$existing = $this->memberships->findLivePair($userId, $placeId, $collectionId);
		if ($existing !== null && $existing->id !== $id) {
			return ApplyResult::rejected(ApplyResult::REASON_DUPLICATE, Serializer::toArray($existing));
		}
		return null;
	}
}
