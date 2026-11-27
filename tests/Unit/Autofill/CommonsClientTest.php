<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Autofill;

use OCA\Tripbook\Autofill\CommonsClient;
use PHPUnit\Framework\TestCase;

final class CommonsClientTest extends TestCase {
	use ServesFixtures;

	public function testCommonsStripsHtmlAndFiltersHosts(): void {
		$client = new CommonsClient($this->fetcherServing([
			'titles=File%3ATour' => 'commons-main-image.json',
			'gcmtitle=Category%3AEiffel' => 'commons-category.json',
		]));

		$suggestions = $client->suggest('Tour Eiffel Wikimedia Commons.jpg', 'Eiffel Tower');

		$this->assertSame([
			[
				'thumbUrl' => 'https://thumb.wikimedia.org/wikipedia/commons/thumb/a/a8/Tour_Eiffel_Wikimedia_Commons.jpg/400px-Tour_Eiffel_Wikimedia_Commons.jpg',
				'fullUrl' => 'https://upload.wikimedia.org/wikipedia/commons/a/a8/Tour_Eiffel_Wikimedia_Commons.jpg',
				'pageUrl' => 'https://commons.wikimedia.org/wiki/File:Tour_Eiffel_Wikimedia_Commons.jpg',
				'author' => 'Jane & Co',
				'license' => 'CC BY-SA 4.0',
				'licenseUrl' => 'https://creativecommons.org/licenses/by-sa/4.0',
			],
			[
				'thumbUrl' => 'https://thumb.wikimedia.org/wikipedia/commons/thumb/b/b1/Eiffel_Tower_at_night.jpg/400px-Eiffel_Tower_at_night.jpg',
				'fullUrl' => 'https://upload.wikimedia.org/wikipedia/commons/b/b1/Eiffel_Tower_at_night.jpg',
				'pageUrl' => 'https://commons.wikimedia.org/wiki/File:Eiffel_Tower_at_night.jpg',
				'author' => 'John Roe',
				'license' => 'CC0',
				'licenseUrl' => 'https://creativecommons.org/publicdomain/zero/1.0/',
			],
			[
				'thumbUrl' => 'https://upload.wikimedia.org/wikipedia/commons/thumb/e/e1/Script_license.jpg/400px-Script_license.jpg',
				'fullUrl' => 'https://upload.wikimedia.org/wikipedia/commons/e/e1/Script_license.jpg',
				'pageUrl' => 'https://commons.wikimedia.org/wiki/File:Script_license.jpg',
				'author' => 'Sam',
				'license' => 'Custom',
				'licenseUrl' => '',
			],
		], $suggestions, 'the main image comes once and first; foreign hosts and unlicensed files are dropped; a non-web license URL is blanked');
	}

	public function testDropsTrackingParametersAndTakesFullFilesOnlyFromTheImageHost(): void {
		$client = new CommonsClient($this->fetcherServing(['gcmtitle=' => 'commons-category.json']));

		$suggestions = $client->suggest(null, 'Eiffel Tower');

		$this->assertSame([], array_filter(array_column($suggestions, 'thumbUrl'), static fn (string $url): bool => str_contains($url, '?')));
		$this->assertSame('https://upload.wikimedia.org/wikipedia/commons/b/b1/Eiffel_Tower_at_night.jpg', $suggestions[1]['fullUrl']);
		$this->assertNotContains('https://thumb.wikimedia.org/wikipedia/commons/f/f1/Full.jpg', array_column($suggestions, 'fullUrl'), 'a full file is only imported from the image host');
		$this->assertContains('https://thumb.wikimedia.org/wikipedia/commons/thumb/a/a8/Tour_Eiffel_Wikimedia_Commons.jpg/400px-Tour_Eiffel_Wikimedia_Commons.jpg', array_column($suggestions, 'thumbUrl'));
	}

	public function testLimitsTheNumberOfSuggestions(): void {
		$client = new CommonsClient($this->fetcherServing(['gcmtitle=' => 'commons-category.json']));

		$this->assertCount(1, $client->suggest(null, 'Eiffel Tower', 1));
	}

	public function testNothingToSearchGivesNoSuggestions(): void {
		$this->assertSame([], (new CommonsClient($this->fetcherServing([])))->suggest(null, null));
	}

	public function testHttpFailureGivesNoSuggestions(): void {
		$this->assertSame([], (new CommonsClient($this->fetcherServing([])))->suggest('Tour Eiffel.jpg', 'Eiffel Tower'));
	}
}
