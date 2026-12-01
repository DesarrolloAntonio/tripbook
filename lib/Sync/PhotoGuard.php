<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\Category;
use OCA\Tripbook\Db\Collection;
use OCA\Tripbook\Db\Membership;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\PlaceRepository;

/**
 * New photos must belong to a live place of the user (anything else, other users' places
 * included, is "not found"). placeId is immutable, and deleting a place tombstones its
 * photos, so existing photos need no check.
 */
final class PhotoGuard implements MutationGuard {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PlaceRepository $places,
	) {
	}

	#[\Override]
	public function check(string $userId, string $id, array $fields, Place|Collection|Membership|Photo|Category|null $current): ?ApplyResult {
		if ($current !== null) {
			return null;
		}
		$place = $this->places->findOwned($userId, (string)($fields['placeId'] ?? ''));
		if ($place === null || $place->deleted) {
			return ApplyResult::rejected(ApplyResult::REASON_NOT_FOUND);
		}
		return null;
	}
}
