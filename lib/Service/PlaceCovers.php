<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\Place;
use OCP\IURLGenerator;

/**
 * The preview URLs of the cover photos that Nextcloud surfaces outside the app.
 */
final class PlaceCovers {
	/** Nextcloud rounds a preview size up to a power of four (at least 64), so this is 256 px. */
	private const int THUMBNAIL_SIZE = 256;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IURLGenerator $urls,
		private readonly PhotoRepository $photos,
	) {
	}

	/**
	 * @param list<Place> $places of one user
	 * @return array<string, string> the preview URL of the cover photo by place id; places without a usable cover are absent
	 */
	public function previews(string $userId, array $places): array {
		$coverIds = array_values(array_filter(array_map(static fn (Place $place): ?string => $place->coverPhotoId, $places)));
		$covers = $this->photos->findOwnedByIds($userId, $coverIds);

		$previews = [];
		foreach ($places as $place) {
			$cover = $place->coverPhotoId === null ? null : ($covers[$place->coverPhotoId] ?? null);
			// The preview of a deleted photo or one without content is a 404.
			if ($cover !== null && !$cover->deleted && $cover->fileId !== null) {
				$previews[$place->id] = $this->urls->linkToRouteAbsolute('ocs.tripbook.photo.preview', ['id' => $cover->id, 'x' => self::THUMBNAIL_SIZE, 'y' => self::THUMBNAIL_SIZE]);
			}
		}
		return $previews;
	}
}
