<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Http;

use OCA\Tripbook\Exception\NoRoute;
use OCA\Tripbook\Http\JsonFetcher;
use OCA\Tripbook\Http\OsrmClient;
use OCA\Tripbook\Http\RequestPace;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class OsrmClientTest extends TestCase {
	private function client(
		IClient $http,
		string $configured = 'https://osrm.example.org/',
		string $footConfigured = 'https://osrm-foot.example.org/',
		?RequestPace $pace = null,
	): OsrmClient {
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($http);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppVersion')->with('tripbook')->willReturn('1.2.3');
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key): string => match ($key) {
				'osrm_foot_url' => $footConfigured,
				default => $configured,
			},
		);
		if ($pace === null) {
			$pace = $this->createStub(RequestPace::class);
			$pace->method('takeTurn')->willReturn(true);
		}
		return new OsrmClient(new JsonFetcher($service, $apps, new NullLogger()), $config, $pace);
	}

	private function response(int $status, string $body): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);
		return $response;
	}

	public function testBuildsLonLatUrlAndParses(): void {
		$http = $this->createMock(IClient::class);
		$http->expects($this->once())->method('get')
			->with(
				'https://osrm.example.org/route/v1/driving/-3.75,40.25;-4.1,41.5?overview=false',
				$this->callback(static fn (array $options): bool => $options['timeout'] === 10
					&& $options['headers']['User-Agent'] === 'Tripbook-Nextcloud-App/1.2.3 (+https://github.com/DesarrolloAntonio/tripbook)'),
			)
			->willReturn($this->response(200, '{"code":"Ok","routes":[{"duration":5400.4,"distance":120345.6}]}'));

		$this->assertSame(
			['durationS' => 5400, 'distanceM' => 120346],
			$this->client($http)->route(40.25, -3.75, 41.5, -4.1),
		);
	}

	public function testReturnsNullOnHttpError(): void {
		$http = $this->createMock(IClient::class);
		$http->method('get')->willThrowException(new \RuntimeException('503'));
		$this->assertNull($this->client($http)->route(40.0, -3.0, 41.0, -4.0));
	}

	public function testReturnsNullOnUnusableBody(): void {
		foreach (['not json', '{"code":"InvalidQuery","routes":[]}', '{"routes":[{"duration":"x","distance":1}]}', '[]'] as $body) {
			$http = $this->createMock(IClient::class);
			$http->method('get')->willReturn($this->response(200, $body));
			$this->assertNull($this->client($http)->route(40.0, -3.0, 41.0, -4.0), $body);
		}
		$http = $this->createMock(IClient::class);
		$http->method('get')->willReturn($this->response(500, '{"routes":[{"duration":1,"distance":1}]}'));
		$this->assertNull($this->client($http)->route(40.0, -3.0, 41.0, -4.0));
	}

	/** @return iterable<string, array{int, string}> */
	public static function answersWithoutRoute(): iterable {
		yield 'no road joins the points' => [400, '{"code":"NoRoute","message":"Impossible route between points"}'];
		yield 'a point is far from every road' => [400, '{"code":"NoSegment","message":"Could not find a matching segment for coordinate 1"}'];
		yield 'the route ends far from the place' => [200, '{"code":"Ok","routes":[{"duration":26048.4,"distance":662210.5}],"waypoints":[{"distance":89.7},{"distance":5534803.2}]}'];
	}

	#[DataProvider('answersWithoutRoute')]
	public function testTellsThatThereIsNoRouteApartFromAFailure(int $status, string $body): void {
		$http = $this->createMock(IClient::class);
		$http->method('get')->willReturn($this->response($status, $body));

		$this->expectException(NoRoute::class);

		$this->client($http)->route(40.4, -3.7, 40.7, -74.0);
	}

	public function testTakesARouteThatStartsAndEndsNearThePoints(): void {
		$http = $this->createMock(IClient::class);
		$http->method('get')->willReturn($this->response(200, '{"code":"Ok","routes":[{"duration":60,"distance":900}],"waypoints":[{"distance":89.7},{"distance":4200}]}'));

		$this->assertSame(['durationS' => 60, 'distanceM' => 900], $this->client($http)->route(40.0, -3.0, 41.0, -4.0));
	}

	public function testDrawsTheRoadThroughSeveralPoints(): void {
		$http = $this->createMock(IClient::class);
		$http->expects($this->once())->method('get')
			->with('https://osrm.example.org/route/v1/driving/-21.9,64.1;-19,63.4;-15.2,64.3?overview=full&geometries=geojson', $this->anything())
			->willReturn($this->response(200, '{"code":"Ok","routes":[{"distance":442000.4,"duration":18000,"legs":[{"distance":187100.2,"duration":7800.6},{"distance":254900.2,"duration":10199.4}],"geometry":{"type":"LineString","coordinates":[[-21.9,64.1],[-20,63.8],[-15.2,64.3]]}}]}'));

		$this->assertSame(
			[
				'distanceM' => 442000,
				'coordinates' => [[-21.9, 64.1], [-20.0, 63.8], [-15.2, 64.3]],
				'legs' => [
					['distanceM' => 187100, 'durationS' => 7801],
					['distanceM' => 254900, 'durationS' => 10199],
				],
			],
			$this->client($http)->line([[64.1, -21.9], [63.4, -19.0], [64.3, -15.2]]),
		);
	}

	public function testDrawsNoRoadWithoutAUsableLine(): void {
		foreach (['{"code":"Ok","routes":[{"distance":1,"duration":1}]}', '{"code":"Ok","routes":[{"distance":1,"duration":1,"geometry":{"coordinates":[[1,2]]}}]}', '{"code":"Ok","routes":[{"distance":1,"duration":1,"geometry":{"coordinates":[[1,2],["x",3]]}}]}'] as $body) {
			$http = $this->createMock(IClient::class);
			$http->method('get')->willReturn($this->response(200, $body));
			$this->assertNull($this->client($http)->line([[40.0, -3.0], [41.0, -4.0]]), $body);
		}
	}

	public function testALineThroughAPointFarFromEveryRoadIsNoRoute(): void {
		$http = $this->createMock(IClient::class);
		$http->method('get')->willReturn($this->response(200, '{"code":"Ok","waypoints":[{"distance":3},{"distance":25001}],"routes":[{"distance":1,"duration":1,"geometry":{"coordinates":[[1,2],[3,4]]}}]}'));

		$this->expectException(NoRoute::class);

		$this->client($http)->line([[40.0, -3.0], [41.0, -4.0]]);
	}

	public function testDrawsAWalkingLineUsingTheFootServiceAndProfile(): void {
		$http = $this->createMock(IClient::class);
		$http->expects($this->once())->method('get')
			->with('https://osrm-foot.example.org/route/v1/foot/-5.9931,37.3861;-5.9903,37.3831?overview=full&geometries=geojson', $this->anything())
			->willReturn($this->response(200, '{"code":"Ok","waypoints":[{"distance":7.6},{"distance":0.2}],"routes":[{"distance":664.7,"duration":533.7,"legs":[{"distance":664.7,"duration":533.7}],"geometry":{"type":"LineString","coordinates":[[-5.9931,37.3861],[-5.9915,37.3848],[-5.9903,37.3831]]}}]}'));

		$this->assertSame(
			[
				'distanceM' => 665,
				'coordinates' => [[-5.9931, 37.3861], [-5.9915, 37.3848], [-5.9903, 37.3831]],
				'legs' => [['distanceM' => 665, 'durationS' => 534]],
			],
			$this->client($http)->line([[37.3861, -5.9931], [37.3831, -5.9903]], OsrmClient::PROFILE_FOOT),
		);
	}

	public function testAWalkingLineThroughAPointFarFromEveryFootwayIsNoRoute(): void {
		$http = $this->createMock(IClient::class);
		$http->method('get')->willReturn($this->response(200, '{"code":"Ok","waypoints":[{"distance":3},{"distance":2001}],"routes":[{"distance":1,"duration":1,"geometry":{"coordinates":[[1,2],[3,4]]}}]}'));

		$this->expectException(NoRoute::class);

		$this->client($http)->line([[37.3861, -5.9931], [37.3831, -5.9903]], OsrmClient::PROFILE_FOOT);
	}

	public function testPacesRequestsToPublicFossgisFootServerAndSkipsWhenTurnDoesNotCome(): void {
		$http = $this->createMock(IClient::class);
		$http->expects($this->never())->method('get');
		$pace = $this->createMock(RequestPace::class);
		$pace->expects($this->once())->method('takeTurn')->with('osrm-foot')->willReturn(false);

		$this->assertNull(
			$this->client($http, footConfigured: 'https://routing.openstreetmap.de/routed-foot', pace: $pace)
				->line([[37.3861, -5.9931], [37.3831, -5.9903]], OsrmClient::PROFILE_FOOT),
		);
	}

	public function testDoesNotPaceSelfHostedFootServer(): void {
		$http = $this->createMock(IClient::class);
		$http->expects($this->once())->method('get')
			->willReturn($this->response(200, '{"code":"Ok","waypoints":[{"distance":1},{"distance":1}],"routes":[{"distance":100,"duration":80,"legs":[{"distance":100,"duration":80}],"geometry":{"type":"LineString","coordinates":[[-5.9931,37.3861],[-5.9903,37.3831]]}}]}'));
		$pace = $this->createMock(RequestPace::class);
		$pace->expects($this->never())->method('takeTurn');

		$this->assertNotNull(
			$this->client($http, footConfigured: 'https://osrm-foot.example.org/', pace: $pace)
				->line([[37.3861, -5.9931], [37.3831, -5.9903]], OsrmClient::PROFILE_FOOT),
		);
	}
}
