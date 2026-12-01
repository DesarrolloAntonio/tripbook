<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\Category;
use OCA\Tripbook\Db\CategoryRepository;
use OCA\Tripbook\Db\Collection;
use OCA\Tripbook\Db\Membership;
use OCA\Tripbook\Db\Photo;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Sync\Validator\PlaceValidator;

/**
 * The references of a place: its cover must be a live photo of that same place, and a category
 * that is not a built-in one must be a live category of the user (other users' rows are
 * treated like unknown ones). Rejected as `validation` on the field.
 */
final class PlaceGuard implements MutationGuard {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PhotoRepository $photos,
		private readonly CategoryRepository $categories,
	) {
	}

	#[\Override]
	public function check(string $userId, string $id, array $fields, Place|Collection|Membership|Photo|Category|null $current): ?ApplyResult {
		$errors = [];
		if (!$this->isValidCover($userId, $id, $fields['coverPhotoId'] ?? null, $current)) {
			$errors['coverPhotoId'] = 'must be a live photo of this place';
		}
		if (!$this->isValidCategory($userId, $fields['category'] ?? null, $current)) {
			$errors['category'] = 'must be a built-in category or one of your categories';
		}
		return $errors === [] ? null : ApplyResult::invalid($errors);
	}

	private function isValidCover(string $userId, string $placeId, mixed $photoId, Place|Collection|Membership|Photo|Category|null $current): bool {
		if (!is_string($photoId)) {
			return true; // absent or null (shape checked by PlaceValidator)
		}
		if ($current instanceof Place && $current->coverPhotoId === $photoId) {
			return true; // unchanged; deleting the cover photo clears it (PhotoCascade)
		}
		$photo = $this->photos->findOwned($userId, $photoId);
		return $photo !== null && !$photo->deleted && $photo->placeId === $placeId;
	}

	private function isValidCategory(string $userId, mixed $category, Place|Collection|Membership|Photo|Category|null $current): bool {
		if (!is_string($category) || in_array($category, PlaceValidator::CATEGORIES, true)) {
			return true; // absent or built-in (shape checked by PlaceValidator)
		}
		if ($current instanceof Place && $current->category === $category) {
			return true; // unchanged; deleting the category moves its places (CategoryDeleteCascade)
		}
		$row = $this->categories->findOwned($userId, $category);
		return $row !== null && !$row->deleted;
	}
}
