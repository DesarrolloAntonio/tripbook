<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Search;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Service\PlaceLinks;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCP\IL10N;
use OCP\Search\SearchResultEntry;

/**
 * Turns places into entries of the unified search.
 */
final class PlaceSearchEntryFactory {
	private const string SUBLINE_SEPARATOR = ' · ';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly PlaceLinks $links,
	) {
	}

	/**
	 * @param list<Place> $places of one user
	 * @return list<SearchResultEntry>
	 */
	public function entries(string $userId, array $places): array {
		$previews = $this->links->coverPreviews($userId, $places);
		$icon = $this->links->appIcon();

		return array_map(
			fn (Place $place): SearchResultEntry => new SearchResultEntry(
				$previews[$place->id] ?? '',
				$place->name,
				$this->subline($place),
				$this->links->place($place->id),
				$icon,
			),
			$places,
		);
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
