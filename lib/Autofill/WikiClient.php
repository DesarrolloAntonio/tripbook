<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Autofill;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Http\JsonFetcher;
use OCP\IAppConfig;

/**
 * Finds a place on Wikipedia (search, then page summary) and enriches it with its Wikidata item.
 * Every failure gives null: autofill then simply has no facts.
 */
class WikiClient {
	public const string SEARCH_URL = 'https://%s.wikipedia.org/w/rest.php/v1/search/page';
	public const string SUMMARY_URL = 'https://%s.wikipedia.org/api/rest_v1/page/summary/%s';
	public const string WIKIDATA_URL = 'https://www.wikidata.org/wiki/Special:EntityData/%s.json';
	public const int SEARCH_LIMIT = 5;
	public const float NEARBY_RADIUS_KM = 25.0;

	// Both end up in URLs: \z, as $ would also accept a trailing newline.
	private const string LANGUAGE_PATTERN = '/^[a-z]{2,3}(-[a-z]+)?\z/';
	private const string WIKIDATA_ID_PATTERN = '/^Q\d+\z/';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly JsonFetcher $fetcher,
		private readonly IAppConfig $config,
	) {
	}

	/**
	 * @param string $lang Wikipedia language edition tried first; the admin's fallback language second
	 * @param float|null $lat with $lon: where the place is; an article located farther than NEARBY_RADIUS_KM is not about it
	 */
	public function lookup(string $query, string $lang, ?float $lat, ?float $lon): ?Facts {
		$fallback = $this->config->getValueString(Application::APP_ID, ConfigLexicon::WIKIPEDIA_FALLBACK_LANG, ConfigLexicon::WIKIPEDIA_FALLBACK_LANG_DEFAULT);
		foreach (array_unique([$lang, $fallback]) as $edition) {
			if (preg_match(self::LANGUAGE_PATTERN, $edition) !== 1) {
				continue;
			}
			$page = $this->findPage($query, $edition, $lat, $lon);
			if ($page !== null) {
				return $this->factsAbout($page, $edition);
			}
		}
		return null;
	}

	private function findPage(string $query, string $lang, ?float $lat, ?float $lon): ?WikipediaPage {
		$unlocated = null;
		foreach ($this->searchArticleKeys($query, $lang) as $key) {
			$page = $this->fetchPage($key, $lang);
			if ($page === null) {
				continue;
			}
			if ($lat === null || $lon === null) {
				return $page;
			}
			if ($page->isWithinKm($lat, $lon, self::NEARBY_RADIUS_KM)) {
				return $page;
			}
			// An article located elsewhere is about another place of that name; one without a
			// position cannot be told apart, and is taken when no article is nearby.
			if (!$page->isLocated()) {
				$unlocated ??= $page;
			}
		}
		return $unlocated;
	}

	/** @return list<string> URL keys of the articles that match, best match first */
	private function searchArticleKeys(string $query, string $lang): array {
		$body = $this->fetcher->getFromPublicService(
			sprintf(self::SEARCH_URL, $lang) . '?' . http_build_query(['q' => $query, 'limit' => self::SEARCH_LIMIT]),
		);
		$keys = [];
		foreach (JsonNode::children($body ?? [], 'pages') as $result) {
			$key = JsonNode::string($result, 'key');
			if ($key !== null) {
				$keys[] = $key;
			}
		}
		return $keys;
	}

	private function fetchPage(string $key, string $lang): ?WikipediaPage {
		$summary = $this->fetcher->getFromPublicService(sprintf(self::SUMMARY_URL, $lang, rawurlencode($key)));
		return $summary === null ? null : WikipediaPage::fromSummary($summary);
	}

	private function fetchEntity(?string $wikidataId): ?WikidataEntity {
		if ($wikidataId === null || preg_match(self::WIKIDATA_ID_PATTERN, $wikidataId) !== 1) {
			return null;
		}
		$entityData = $this->fetcher->getFromPublicService(sprintf(self::WIKIDATA_URL, $wikidataId));
		return $entityData === null ? null : WikidataEntity::fromEntityData($entityData, $wikidataId);
	}

	private function factsAbout(WikipediaPage $page, string $lang): Facts {
		$entity = $this->fetchEntity($page->wikidataId);
		return new Facts(
			title: $page->title,
			summary: $page->summary,
			lang: $lang,
			pageUrl: $page->url,
			wikidataId: $entity === null ? null : $page->wikidataId,
			website: $entity?->website,
			lat: $entity?->lat ?? $page->lat,
			lon: $entity?->lon ?? $page->lon,
			instanceOf: $entity->instanceOf ?? [],
			commonsCategory: $entity?->commonsCategory,
			mainImage: $entity?->mainImage,
		);
	}
}
