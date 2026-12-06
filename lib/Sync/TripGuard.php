<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\SyncEntity;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripPhotoRepository;

/**
 * A trip's cover is null or a visible live photo of that same trip.
 */
final class TripGuard implements MutationGuard {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripPhotoRepository $photos,
	) {
	}

	#[\Override]
	public function check(string $userId, string $id, array $fields, ?SyncEntity $current): ?ApplyResult {
		$photoId = $fields['coverPhotoId'] ?? null;
		if (!is_string($photoId)) {
			return null; // absent or null (shape checked by TripValidator)
		}
		if ($current instanceof Trip && $current->coverPhotoId === $photoId) {
			return null; // unchanged; hiding or deleting the cover clears it (TripPhotoCascade)
		}
		$photo = $this->photos->findOwned($userId, $photoId);
		if ($photo !== null && !$photo->deleted && !$photo->hidden && $photo->tripId === $id) {
			return null;
		}
		return ApplyResult::invalid(['coverPhotoId' => 'must be a visible photo of this trip']);
	}
}
