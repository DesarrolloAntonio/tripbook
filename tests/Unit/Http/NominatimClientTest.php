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

	/** @param list<array<string, mixed>> $hits */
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
