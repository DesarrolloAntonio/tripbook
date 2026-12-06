<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Tests\Integration\Autofill\NominatimStub;
use OCP\IAppConfig;
use OCP\Server;

/**
 * The location search over HTTP, against a stub Nominatim server whose answer the first word of
 * the search picks (tests/fixtures/autofill/nominatim-router.php).
 */
final class GeocodeControllerTest extends OcsHttpTestCase {
	/** The limit of searches per minute and user, as the controller declares it. */
	private const int SEARCHES_PER_MINUTE = 30;

	private static ?NominatimStub $nominatim = null;
	private static ?string $nominatimUrlBefore = null;

	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();
		$config = Server::get(IAppConfig::class);
		self::$nominatimUrlBefore = $config->hasKey(Application::APP_ID, ConfigLexicon::NOMINATIM_URL)
			? $config->getValueString(Application::APP_ID, ConfigLexicon::NOMINATIM_URL)
			: null;
		self::$nominatim = NominatimStub::start();
		$config->setValueString(Application::APP_ID, ConfigLexicon::NOMINATIM_URL, self::$nominatim->url);
	}

	public static function tearDownAfterClass(): void {
		$config = Server::get(IAppConfig::class);
		if (self::$nominatimUrlBefore === null) {
			$config->deleteKey(Application::APP_ID, ConfigLexicon::NOMINATIM_URL);
		} else {
			$config->setValueString(Application::APP_ID, ConfigLexicon::NOMINATIM_URL, self::$nominatimUrlBefore);
		}
		self::$nominatim?->stop();
		self::$nominatim = null;
		parent::tearDownAfterClass();
	}

	/**
	 * A search no other test made: results are cached by their text.
	 *
	 * @return array{status: int, headers: array<string, string>, data: mixed, body: string}
	 */
	private function search(string $firstWord): array {
		return $this->request('GET', '/geocode?q=' . rawurlencode($firstWord . ' ' . bin2hex(random_bytes(4))));
	}

	public function testASearchGivesThePlacesTheServiceFound(): void {
		$found = $this->search('eiffel');

		$this->assertSame(200, $found['status'], $found['body']);
		$this->assertSame([['lat' => 48.8582599, 'lon' => 2.2945006, 'label' => 'Eiffel Tower, Paris, France']], $found['data']);
	}

	public function testNothingFoundIsAnEmptyListAndAServiceThatFailsIsABadGateway(): void {
		$nothing = $this->search('empty');
		$this->assertSame([200, []], [$nothing['status'], $nothing['data']]);

		$down = $this->search('down');
		$this->assertSame(502, $down['status']);
		$this->assertSame('The geocoding service is not available', $down['data']['message']);
	}

	public function testASearchHasOneToTwoHundredCharacters(): void {
		foreach (['', '%20%20', str_repeat('a', 201)] as $q) {
			$refused = $this->request('GET', '/geocode?q=' . $q);
			$this->assertSame(400, $refused['status'], $q);
			$this->assertArrayHasKey('q', $refused['data']['errors']);
		}
		$this->assertSame(200, $this->request('GET', '/geocode?q=' . str_repeat('a', 200))['status']);
	}

	public function testSearchesOverTheLimitOfAMinuteAreRefusedForThatUserOnly(): void {
		// Refused before the controller runs: a search that would be a 400 costs no request to the service.
		$statuses = [];
		for ($i = 0; $i <= self::SEARCHES_PER_MINUTE && !in_array(429, $statuses, true); $i++) {
			$statuses[] = $this->request('GET', '/geocode?q=', null, [], $this->otherUserId)['status'];
		}

		$this->assertSame(429, array_pop($statuses), 'the limit is enforced');
		$this->assertSame([400], array_values(array_unique($statuses)), 'and only from the limit on');
		$this->assertCount(self::SEARCHES_PER_MINUTE, $statuses);
		$this->assertSame(400, $this->request('GET', '/geocode?q=')['status'], 'another user is not held back');
	}
}
