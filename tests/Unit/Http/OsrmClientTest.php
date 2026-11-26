<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Http;

use OCA\Tripbook\Http\JsonFetcher;
use OCA\Tripbook\Http\OsrmClient;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class OsrmClientTest extends TestCase {
	private function client(IClient $http, string $configured = 'https://osrm.example.org/'): OsrmClient {
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($http);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppVersion')->with('tripbook')->willReturn('1.2.3');
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->with('tripbook', 'osrm_url')->willReturn($configured);
		return new OsrmClient(new JsonFetcher($service, $apps, new NullLogger()), $config);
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
					&& $options['headers']['User-Agent'] === 'Tripbook-Nextcloud-App/1.2.3'),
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
		foreach (['not json', '{"code":"NoRoute","routes":[]}', '{"routes":[{"duration":"x","distance":1}]}', '[]'] as $body) {
			$http = $this->createMock(IClient::class);
			$http->method('get')->willReturn($this->response(200, $body));
			$this->assertNull($this->client($http)->route(40.0, -3.0, 41.0, -4.0), $body);
		}
		$http = $this->createMock(IClient::class);
		$http->method('get')->willReturn($this->response(500, '{"routes":[{"duration":1,"distance":1}]}'));
		$this->assertNull($this->client($http)->route(40.0, -3.0, 41.0, -4.0));
	}
}
