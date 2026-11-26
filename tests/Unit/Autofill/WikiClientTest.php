<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Autofill;

use OCA\Tripbook\Autofill\WikiClient;
use OCA\Tripbook\Http\JsonFetcher;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

final class WikiClientTest extends TestCase {
	use ServesFixtures;

	private function client(JsonFetcher $fetcher, string $fallbackLang = 'en'): WikiClient {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->with('tripbook', 'wikipedia_fallback_lang')->willReturn($fallbackLang);
		return new WikiClient($fetcher, $config);
	}

	public function testLookupBuildsFacts(): void {
		$client = $this->client($this->fetcherServing([
			'https://fr.wikipedia.org/w/rest.php/v1/search/page?q=Tour+Eiffel&limit=5' => 'wikipedia-search-fr.json',
			'https://fr.wikipedia.org/api/rest_v1/page/summary/Tour_Eiffel' => 'wikipedia-summary-fr-tour-eiffel.json',
			'https://www.wikidata.org/wiki/Special:EntityData/Q243.json' => 'wikidata-q243.json',
		]));

		$facts = $client->lookup('Tour Eiffel', 'fr', null, null);

		$this->assertNotNull($facts);
		$this->assertSame('Tour Eiffel', $facts->title);
		$this->assertStringStartsWith('La tour Eiffel est', $facts->summary);
		$this->assertSame('fr', $facts->lang);
		$this->assertSame('https://fr.wikipedia.org/wiki/Tour_Eiffel', $facts->pageUrl);
		$this->assertSame('https://www.toureiffel.paris/', $facts->website);
		$this->assertSame(48.85826, $facts->lat);
		$this->assertSame(2.2945, $facts->lon);
		$this->assertSame(['Q570116', 'Q41176'], $facts->instanceOf);
		$this->assertSame('Eiffel Tower', $facts->commonsCategory);
		$this->assertSame('Tour Eiffel Wikimedia Commons.jpg', $facts->mainImage);
	}

	public function testFallbackLanguage(): void {
		$client = $this->client($this->fetcherServing([
			'https://en.wikipedia.org/w/rest.php/v1/search/page?q=Eiffel+Tower&limit=5' => 'wikipedia-search-en.json',
			'https://en.wikipedia.org/api/rest_v1/page/summary/Eiffel_Tower_%28' => 'wikipedia-summary-en-texas-replica.json',
			'https://en.wikipedia.org/api/rest_v1/page/summary/Eiffel_Tower' => 'wikipedia-summary-en-eiffel-tower.json',
		]));

		$facts = $client->lookup('Eiffel Tower', 'de', null, null);

		$this->assertNotNull($facts);
		$this->assertSame('en', $facts->lang);
		$this->assertSame('Eiffel Tower (Paris, Texas)', $facts->title, 'without coordinates the first search result wins');
		$this->assertNull($facts->website, 'a failing Wikidata call still leaves the Wikipedia facts');
	}

	public function testPrefersNearbyResult(): void {
		$client = $this->client($this->fetcherServing([
			'https://en.wikipedia.org/w/rest.php/v1/search/page?q=Eiffel+Tower&limit=5' => 'wikipedia-search-en.json',
			'https://en.wikipedia.org/api/rest_v1/page/summary/Eiffel_Tower_%28' => 'wikipedia-summary-en-texas-replica.json',
			'https://en.wikipedia.org/api/rest_v1/page/summary/Eiffel_Tower' => 'wikipedia-summary-en-eiffel-tower.json',
		]));

		$facts = $client->lookup('Eiffel Tower', 'en', 48.86, 2.35);

		$this->assertNotNull($facts);
		$this->assertSame('Eiffel Tower', $facts->title);
	}

	public function testFallsBackToFirstResultWhenNoneIsNearby(): void {
		$client = $this->client($this->fetcherServing([
			'https://en.wikipedia.org/w/rest.php/v1/search/page?q=Eiffel+Tower&limit=5' => 'wikipedia-search-en.json',
			'https://en.wikipedia.org/api/rest_v1/page/summary/Eiffel_Tower_%28' => 'wikipedia-summary-en-texas-replica.json',
			'https://en.wikipedia.org/api/rest_v1/page/summary/Eiffel_Tower' => 'wikipedia-summary-en-eiffel-tower.json',
		]));

		$facts = $client->lookup('Eiffel Tower', 'en', -33.86, 151.21);

		$this->assertNotNull($facts);
		$this->assertSame('Eiffel Tower (Paris, Texas)', $facts->title);
	}

	public function testHttpFailureReturnsNull(): void {
		$this->assertNull($this->client($this->fetcherServing([]))->lookup('Eiffel Tower', 'en', null, null));
	}

	public function testMalformedLanguageNeverBuildsAHost(): void {
		$fetcher = $this->createMock(JsonFetcher::class);
		$fetcher->expects($this->never())->method('getFromPublicService');

		$this->assertNull($this->client($fetcher, 'en.evil.example.org/#')->lookup('Eiffel Tower', 'evil.example.org/#', null, null));
	}
}
