<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Http;

use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Http\JsonFetcher;
use OCA\Tripbook\Http\NominatimClient;
use OCA\Tripbook\Http\RequestPace;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class NominatimClientTest extends TestCase {
	private IClient&MockObject $http;
	private RequestPace&MockObject $pace;

	protected function setUp(): void {
		$this->http = $this->createMock(IClient::class);
		$this->pace = $this->createMock(RequestPace::class);
	}

	/** @return iterable<string, array{array<string, mixed>}> */
	public static function unusableHits(): iterable {
		yield 'no label' => [['lat' => '1', 'lon' => '2']];
		yield 'blank label' => [['lat' => '1', 'lon' => '2', 'display_name' => "  \t"]];
		yield 'empty label' => [['lat' => '1', 'lon' => '2', 'display_name' => '']];
		yield 'latitude too high' => [['lat' => '90.5', 'lon' => '2', 'display_name' => 'X']];
		yield 'latitude too low' => [['lat' => '-91', 'lon' => '2', 'display_name' => 'X']];
		yield 'longitude too high' => [['lat' => '1', 'lon' => '180.1', 'display_name' => 'X']];
		yield 'longitude too low' => [['lat' => '1', 'lon' => '-181', 'display_name' => 'X']];
		yield 'not a number' => [['lat' => 'x', 'lon' => '2', 'display_name' => 'X']];
	}

	/** @param array<string, mixed> $hit */
	#[DataProvider('unusableHits')]
	public function testSkipsUnusableHits(array $hit): void {
		$this->assertSame([], $this->client([$hit])->search('x'));
	}

	public function testKeepsUsableHitsAndTheEdgesOfTheGlobe(): void {
		$client = $this->client([
			['lat' => '-90', 'lon' => '180', 'display_name' => 'South Pole'],
			['lat' => '1', 'lon' => '2', 'display_name' => ''],
			['lat' => '40.4', 'lon' => '-3.7', 'display_name' => 'Madrid'],
		]);

		$this->assertSame([
			['lat' => -90.0, 'lon' => 180.0, 'label' => 'South Pole'],
			['lat' => 40.4, 'lon' => -3.7, 'label' => 'Madrid'],
		], $client->search('x'));
	}

	public function testKnowsThePublicServiceHoweverItsUrlIsWritten(): void {
		$this->assertTrue($this->client([], 'https://Nominatim.OpenStreetMap.org/')->usesPublicService());
		$this->assertFalse($this->client([])->usesPublicService());
	}

	public function testWaitsForItsTurnBeforeAskingThePublicService(): void {
		$this->pace->expects($this->once())->method('takeTurn')->willReturn(true);

		$results = $this->client([['lat' => '1', 'lon' => '2', 'display_name' => 'X']], ConfigLexicon::NOMINATIM_URL_DEFAULT)->search('x');

		$this->assertCount(1, $results ?? []);
	}

	public function testDoesNotAskThePublicServiceWhenItsTurnDoesNotCome(): void {
		$this->pace->method('takeTurn')->willReturn(false);
		$client = $this->client([], ConfigLexicon::NOMINATIM_URL_DEFAULT);
		$this->http->expects($this->never())->method('get');

		$this->assertNull($client->search('x'));
	}

	public function testAsksAnOwnServiceWithoutWaiting(): void {
		$this->pace->expects($this->never())->method('takeTurn');

		$this->assertSame([], $this->client([])->search('x'));
	}

	/** @return iterable<string, array{array<string, mixed>, string}> */
	public static function placesAndTheirNames(): iterable {
		yield 'a sight has its own name' => [['category' => 'tourism', 'name' => 'Geysir', 'address' => ['village' => 'Haukadalur']], 'Geysir'];
		yield 'so has a natural feature' => [['category' => 'natural', 'name' => 'Gullfoss', 'address' => ['county' => 'Bláskógabyggð']], 'Gullfoss'];
		yield 'a shop is named after its village' => [['category' => 'shop', 'name' => 'Bónus', 'address' => ['village' => 'Vík', 'county' => 'Mýrdalshreppur']], 'Vík'];
		yield 'a sight without a name too' => [['category' => 'tourism', 'name' => '', 'address' => ['town' => 'Selfoss']], 'Selfoss'];
		yield 'a town before its municipality' => [['category' => 'highway', 'name' => 'Austurvegur', 'address' => ['municipality' => 'Árborg', 'town' => 'Selfoss']], 'Selfoss'];
		yield 'the county when nothing smaller is known' => [['category' => 'highway', 'address' => ['county' => 'Skaftárhreppur', 'country' => 'Ísland']], 'Skaftárhreppur'];
		yield 'nothing with a name' => [['category' => 'highway', 'address' => ['country' => 'Ísland']], ''];
		yield 'the open sea' => [['error' => 'Unable to geocode'], ''];
		yield 'a landmark in the address' => [['category' => 'building', 'name' => '', 'address' => ['tourism' => 'Real Alcázar', 'city' => 'Sevilla']], 'Real Alcázar'];
		yield 'a neighbourhood disambiguates a city' => [['category' => 'highway', 'name' => 'Calle Mateos Gago', 'address' => ['neighbourhood' => 'Santa Cruz', 'city' => 'Sevilla']], 'Santa Cruz, Sevilla'];
		yield 'a hamlet comes before its municipality' => [['category' => 'highway', 'name' => 'ZA-104', 'address' => ['hamlet' => 'Ribadelago', 'municipality' => 'Galende']], 'Ribadelago'];
		yield 'a waterway has its own name' => [['category' => 'waterway', 'name' => 'Río Sil', 'address' => ['municipality' => 'Sober']], 'Río Sil'];
	}

	/** @param array<string, mixed> $place */
	#[DataProvider('placesAndTheirNames')]
	public function testNamesWhatIsAtAPoint(array $place, string $name): void {
		$this->assertSame($name, $this->client($place)->nameAt(64.3104, -20.3024));
	}

	public function testAsksForThePointInTheLanguageGiven(): void {
		$client = $this->client(['category' => 'tourism', 'name' => 'Geysir']);
		$this->http->expects($this->once())->method('get')->with(
			'https://nominatim.example.org/reverse?lat=64.3104&lon=-20.3024&format=jsonv2&zoom=18&addressdetails=1',
			$this->callback(static fn (array $options): bool => ($options['headers']['Accept-Language'] ?? null) === 'es'),
		);

		$client->nameAt(64.3104, -20.3024, 'es');
	}

	public function testNamesNothingWhenItsTurnAtThePublicServiceDoesNotCome(): void {
		$this->pace->method('takeTurn')->willReturn(false);

		$this->assertNull($this->client(['category' => 'tourism', 'name' => 'Geysir'], ConfigLexicon::NOMINATIM_URL_DEFAULT)->nameAt(64.3104, -20.3024));
	}

	/** @param array<array-key, mixed> $hits the body the service answers: the hits of a search, or what is at a point */
	private function client(array $hits, string $url = 'https://nominatim.example.org'): NominatimClient {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getBody')->willReturn(json_encode($hits, JSON_THROW_ON_ERROR));
		$this->http->method('get')->willReturn($response);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($this->http);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppVersion')->willReturn('1.0.0');
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($url);
		return new NominatimClient(new JsonFetcher($clients, $apps, new NullLogger()), $config, $this->pace);
	}
}
