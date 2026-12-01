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
use OCA\Tripbook\Sync\Validator\PlaceValidator;

/**
 * Deleting a category moves its live places to the general category with the same version,
 * as a change of their category field, and refreshes their link previews.
 */
final class CategoryDeleteCascade implements DeleteCascade {
	private const string FIELD = 'category';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PlaceRepository $places,
		private readonly RowStamper $stamper,
		private readonly ReferenceCacheHook $referenceCache,
	) {
	}

	#[\Override]
	public function afterDelete(string $userId, Place|Collection|Membership|Photo|Category $deleted, int $version): void {
		if (!$deleted instanceof Category) {
			return;
		}
		foreach ($this->places->findLiveByCategory($userId, $deleted->id) as $place) {
			$place->category = PlaceValidator::CATEGORY_GENERAL;
			$this->stamper->stamp($place, $version, [self::FIELD]);
			$this->places->update($place);
			$this->referenceCache->afterWrite($userId, $place, $version, [self::FIELD]);
		}
	}
}
