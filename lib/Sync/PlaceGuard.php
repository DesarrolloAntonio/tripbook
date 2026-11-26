<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\Collection;
use OCA\Tripbook\Db\Membership;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\Place;

/**
 * A place's cover must be a live photo of that same place (other users' photos are
 * treated like unknown ones). Rejected as `validation` on the coverPhotoId field.
 */
final class PlaceGuard implements MutationGuard {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PhotoRepository $photos,
	) {
	}

	#[\Override]
	public function check(string $userId, string $id, array $fields, Place|Collection|Membership|Photo|null $current): ?ApplyResult {
		if (!isset($fields['coverPhotoId']) || !is_string($fields['coverPhotoId'])) {
			return null; // absent or null (shape checked by PlaceValidator)
		}
		$photoId = $fields['coverPhotoId'];
		if ($current instanceof Place && $current->coverPhotoId === $photoId) {
			return null; // unchanged; deleting the cover photo clears it (PhotoCascade)
		}
		$photo = $this->photos->findOwned($userId, $photoId);
		if ($photo === null || $photo->deleted || $photo->placeId !== $id) {
			return ApplyResult::invalid(['coverPhotoId' => 'must be a live photo of this place']);
		}
		return null;
	}
}
