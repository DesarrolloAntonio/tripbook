<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\Place;
use OCP\IURLGenerator;

/**
 * The absolute URLs that Nextcloud surfaces outside the app (unified search, dashboard) point to.
 */
final class PlaceLinks {
	/** Nextcloud rounds a preview size up to a power of four (at least 64), so this is 256 px. */
	private const int THUMBNAIL_SIZE = 256;
	private const string APP_ROUTE = 'tripbook.page.index';
	/** The route of /place/{id}: the framework appends the `place` postfix to the app route. */
	private const string PLACE_ROUTE = self::APP_ROUTE . 'place';
	/** The front end router shows the form to create a place at /place/new, which the server route /place/{id} serves. */
	private const string NEW_PLACE_ID = 'new';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IURLGenerator $urls,
		private readonly PhotoRepository $photos,
	) {
	}

	public function app(): string {
		return $this->urls->linkToRouteAbsolute(self::APP_ROUTE);
	}

	public function place(string $placeId): string {
		return $this->urls->linkToRouteAbsolute(self::PLACE_ROUTE, ['id' => $placeId]);
	}

	public function newPlace(): string {
		return $this->place(self::NEW_PLACE_ID);
	}

	/** The dark glyph: Nextcloud inverts it itself where the background is dark. */
	public function appIcon(): string {
		return $this->urls->getAbsoluteURL($this->urls->imagePath(Application::APP_ID, 'app-dark.svg'));
	}

	/**
	 * @param list<Place> $places of one user
	 * @return array<string, string> the preview URL of the cover photo by place id; places without a usable cover are absent
	 */
	public function coverPreviews(string $userId, array $places): array {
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
