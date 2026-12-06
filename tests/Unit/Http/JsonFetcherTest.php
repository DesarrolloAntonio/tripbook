<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Http;

use OCA\Tripbook\Http\JsonFetcher;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class JsonFetcherTest extends TestCase {
	public function testFailureLogsNeitherUrlNorExceptionObject(): void {
		$url = 'https://osrm.example.org/route/v1/driving/-3.7038,40.4168;1,2?overview=false';
		$http = $this->createMock(IClient::class);
		$http->method('get')->willThrowException(new \RuntimeException('cURL error 6: could not resolve ' . $url));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->logicalNot($this->stringContains('osrm')),
			$this->callback(static function (array $context): bool {
				return !array_key_exists('exception', $context)
					&& !str_contains(json_encode($context, JSON_THROW_ON_ERROR), '40.4168')
					&& !str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'osrm.example.org')
					&& ($context['error'] ?? null) === \RuntimeException::class;
			}),
		);

		$this->assertNull($this->fetcherUsing($http, $logger)->getFromConfiguredService($url));
	}

	public function testAStatusThatIsNoAnswerIsLoggedWithoutTheUrl(): void {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(503);
		$http = $this->createMock(IClient::class);
		$http->method('get')->willReturn($response);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->anything(), ['app' => 'tripbook', 'error' => 'HTTP 503']);

		$this->assertNull($this->fetcherUsing($http, $logger)->getFromConfiguredService('https://osrm.example.org/route'));
	}

	public function testTheBodyOfAnErrorStatusIsReadWhenTheCallerTakesItAsAnAnswer(): void {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(400);
		$response->method('getBody')->willReturn('{"code":"NoRoute"}');
		$http = $this->createMock(IClient::class);
		$http->method('get')->willReturn($response);

		$body = $this->fetcherUsing($http)->getFromConfiguredService('https://osrm.example.org/route', [], [200, 400]);

		$this->assertSame(['code' => 'NoRoute'], $body);
	}

	public function testAllowsLocalAddressesForTheAdminConfiguredServices(): void {
		$http = $this->createMock(IClient::class);
		$http->expects($this->once())->method('get')->with(
			'http://10.0.0.5:5000/route',
			$this->callback(static fn (array $options): bool => ($options['nextcloud']['allow_local_address'] ?? null) === true
				&& $options['timeout'] === JsonFetcher::TIMEOUT_SECONDS
				&& $options['headers']['User-Agent'] === 'Tripbook-Nextcloud-App/1.0.0 (+https://github.com/DesarrolloAntonio/tripbook)'),
		)->willReturn($this->okResponse());

		$this->assertSame(['ok' => true], $this->fetcherUsing($http)->getFromConfiguredService('http://10.0.0.5:5000/route'));
	}

	public function testRefusesLocalAddressesForPublicServices(): void {
		$http = $this->createMock(IClient::class);
		$http->expects($this->once())->method('get')->with(
			'https://en.wikipedia.org/w/rest.php/v1/search/page',
			$this->callback(static fn (array $options): bool => ($options['nextcloud']['allow_local_address'] ?? null) === false),
		)->willReturn($this->okResponse());

		$this->assertSame(['ok' => true], $this->fetcherUsing($http)->getFromPublicService('https://en.wikipedia.org/w/rest.php/v1/search/page'));
	}

	private function okResponse(): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getBody')->willReturn('{"ok": true}');
		return $response;
	}

	/** A fetcher reporting app version 1.0.0 whose HTTP client is the given one. */
	private function fetcherUsing(IClient $http, ?LoggerInterface $logger = null): JsonFetcher {
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($http);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppVersion')->willReturn('1.0.0');
		return new JsonFetcher($service, $apps, $logger ?? $this->createMock(LoggerInterface::class));
	}
}
