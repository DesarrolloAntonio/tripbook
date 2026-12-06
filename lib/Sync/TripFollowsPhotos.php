<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripRepository;

/**
 * A trip follows its photos and its stops: every change of them stamps the trip with the
 * change's version, so the trip reappears in pull. The trip's own fields change only when a photo change touches
 * them: the cover photo left the trip, or the first import tells where the photos came from.
 */
final class TripFollowsPhotos {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
		private readonly RowStamper $stamper,
	) {
	}

	/**
	 * @param ?string $removedPhotoId a photo hidden or deleted: the cover is cleared if it was that photo
	 * @param array{kind: string, ref: string}|null $source where imported photos came from; kept once set
	 */
	public function stamp(Trip $trip, int $version, ?string $removedPhotoId = null, ?array $source = null): void {
		$changed = [];
		if ($removedPhotoId !== null && $trip->coverPhotoId === $removedPhotoId) {
			$trip->coverPhotoId = null;
			$changed[] = 'coverPhotoId';
		}
		if ($trip->source === null && $source !== null) {
			$trip->source = $source;
			$changed[] = 'source';
		}
		$this->stamper->stamp($trip, $version, $changed);
		$this->trips->update($trip);
	}
}
