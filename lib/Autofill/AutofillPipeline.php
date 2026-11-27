<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Autofill;

use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\GeocodeService;
use OCA\Tripbook\Sync\Validator\PlaceValidator;

/**
 * Drafts a place from a search: locate it (Nominatim), gather facts (Wikipedia, Wikidata) and
 * suggest photos (Commons); when the AI is available, also writes the prompt asking it for the
 * texts. Every value passes the place rules before it enters the draft.
 *
 * Calls external services: run it in a background job only.
 *
 * @psalm-import-type TripbookGeocodeResult from ResponseDefinitions
 */
final class AutofillPipeline {
	private const string OSM_URL = 'https://www.openstreetmap.org/?mlat=%1$s&mlon=%2$s#map=17/%1$s/%2$s';
	private const string WIKIDATA_URL = 'https://www.wikidata.org/wiki/%s';
	private const string COMMONS_CATEGORY_URL = 'https://commons.wikimedia.org/wiki/Category:%s';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly GeocodeService $geocode,
		private readonly WikiClient $wiki,
		private readonly CommonsClient $commons,
		private readonly CategoryMapper $categories,
		private readonly PlaceValidator $validator,
		private readonly AutofillAvailability $availability,
	) {
	}

	/**
	 * @param string $query normalized search text
	 * @param string $lang language code of the texts
	 * @return GatheredDraft|null null when neither the geocoder nor Wikipedia know the place
	 */
	public function draft(string $userId, string $query, string $lang): ?GatheredDraft {
		$location = $this->locate($query, $lang);
		$facts = $this->wiki->lookup($query, $lang, $location['lat'] ?? null, $location['lon'] ?? null);
		if ($location === null && $facts === null) {
			return null;
		}

		$draft = new Draft();
		if ($location !== null) {
			$this->addLocation($draft, $location);
		}
		if ($facts === null) {
			return new GatheredDraft($draft, null);
		}
		$this->addFacts($draft, $facts, $location === null);
		$this->addPhotoSuggestions($draft, $facts);
		$aiPrompt = $this->availability->isAiAvailableFor($userId) ? AiDrafter::prompt($facts, $location, $lang) : null;
		return new GatheredDraft($draft, $aiPrompt);
	}

	/** @return TripbookGeocodeResult|null the best match */
	private function locate(string $query, string $lang): ?array {
		try {
			return $this->geocode->search($query, $lang)[0] ?? null;
		} catch (UpstreamFailed) {
			// Already logged by the fetcher; the draft is then built from Wikipedia alone.
			return null;
		}
	}

	/** @param TripbookGeocodeResult $location */
	private function addLocation(Draft $draft, array $location): void {
		$draft->fill($this->validator->validFields([
			'name' => trim(explode(',', $location['label'])[0]),
			'latitude' => $location['lat'],
			'longitude' => $location['lon'],
			'locationText' => $location['label'],
		]), Draft::OSM);
		$draft->cite(Draft::OSM, sprintf(self::OSM_URL, $location['lat'], $location['lon']));
	}

	/** @param bool $withCoordinates the article's coordinates, used when the geocoder found nothing */
	private function addFacts(Draft $draft, Facts $facts, bool $withCoordinates): void {
		$article = ['name' => $facts->title, 'description' => $facts->summary];
		if ($withCoordinates) {
			$article += ['latitude' => $facts->lat, 'longitude' => $facts->lon];
		}
		$draft->fill($this->validator->validFields($article), Draft::WIKIPEDIA);
		$draft->cite(Draft::WIKIPEDIA, $facts->pageUrl);

		if ($facts->wikidataId !== null) {
			$draft->fill($this->validator->validFields(['category' => $this->knownCategory($facts), 'link' => $facts->website]), Draft::WIKIDATA);
			$draft->cite(Draft::WIKIDATA, sprintf(self::WIKIDATA_URL, $facts->wikidataId));
		}
	}

	/** null when the place's types map to no specific category (the draft keeps the default) */
	private function knownCategory(Facts $facts): ?string {
		$category = $this->categories->map($facts->instanceOf);
		return $category === CategoryMapper::DEFAULT_CATEGORY ? null : $category;
	}

	private function addPhotoSuggestions(Draft $draft, Facts $facts): void {
		$suggestions = $this->commons->suggest($facts->mainImage, $facts->commonsCategory);
		if ($suggestions === []) {
			return;
		}
		$draft->suggestPhotos($suggestions);
		$draft->cite(Draft::COMMONS, $facts->commonsCategory === null
			? $suggestions[0]['pageUrl']
			: sprintf(self::COMMONS_CATEGORY_URL, rawurlencode(str_replace(' ', '_', $facts->commonsCategory))));
	}
}
