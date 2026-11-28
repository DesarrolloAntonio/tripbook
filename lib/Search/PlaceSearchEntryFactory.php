<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Search;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Search\SearchResultEntry;

/**
 * Turns places into entries of the unified search.
 */
final class PlaceSearchEntryFactory {
	/** Nextcloud rounds a preview size up to a power of four (at least 64), so this is 256 px. */
	private const int THUMBNAIL_SIZE = 256;
	/** The route of /place/{id}: the framework appends the `place` postfix to `tripbook.page.index`. */
	private const string PLACE_ROUTE = 'tripbook.page.indexplace';
	private const string SUBLINE_SEPARATOR = ' · ';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IURLGenerator $urls,
		private readonly IL10N $l10n,
		private readonly PhotoRepository $photos,
	) {
	}

	/**
	 * @param list<Place> $places of one user
	 * @return list<SearchResultEntry>
	 */
	public function entries(string $userId, array $places): array {
		$coverIds = array_values(array_filter(array_map(static fn (Place $place): ?string => $place->coverPhotoId, $places)));
		$covers = $this->photos->findOwnedByIds($userId, $coverIds);

		$entries = [];
		foreach ($places as $place) {
			$cover = $place->coverPhotoId === null ? null : ($covers[$place->coverPhotoId] ?? null);
			// The preview of a deleted photo or one without content is a 404.
			$hasPreview = $cover !== null && !$cover->deleted && $cover->fileId !== null;
			$entries[] = new SearchResultEntry(
				$hasPreview ? $this->urls->linkToRouteAbsolute('ocs.tripbook.photo.preview', ['id' => $cover->id, 'x' => self::THUMBNAIL_SIZE, 'y' => self::THUMBNAIL_SIZE]) : '',
				$place->name,
				$this->subline($place),
				$this->urls->linkToRouteAbsolute(self::PLACE_ROUTE, ['id' => $place->id]),
				$this->urls->getAbsoluteURL($this->urls->imagePath(Application::APP_ID, 'app.svg')),
			);
		}
		return $entries;
	}

	private function subline(Place $place): string {
		return implode(self::SUBLINE_SEPARATOR, array_filter([$place->locationText, $this->categoryName($place->category)]));
	}

	private function categoryName(string $category): string {
		return match ($category) {
			PlaceValidator::CATEGORY_GENERAL => $this->l10n->t('General'),
			PlaceValidator::CATEGORY_PLACE => $this->l10n->t('Place'),
			PlaceValidator::CATEGORY_HOTEL => $this->l10n->t('Hotel'),
			PlaceValidator::CATEGORY_TOUR => $this->l10n->t('Tour'),
			PlaceValidator::CATEGORY_ROUTE => $this->l10n->t('Route'),
			default => '',
		};
	}
}
