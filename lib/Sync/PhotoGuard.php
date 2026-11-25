<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Sync;

use OCA\Viajes\Db\Collection;
use OCA\Viajes\Db\Membership;
use OCA\Viajes\Db\Photo;
use OCA\Viajes\Db\Place;
use OCA\Viajes\Db\PlaceRepository;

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
	public function check(string $userId, string $id, array $fields, Place|Collection|Membership|Photo|null $current): ?ApplyResult {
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
