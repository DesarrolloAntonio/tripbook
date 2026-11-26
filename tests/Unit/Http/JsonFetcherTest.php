<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Tests\Unit\Http;

use OCA\Viajes\Http\JsonFetcher;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class JsonFetcherTest extends TestCase {
	public function testFailureLogsNeitherUrlNorExceptionObject(): void {
		$url = 'https://osrm.example.org/route/v1/driving/-3.7038,40.4168;1,2?overview=false';
		$http = $this->createMock(IClient::class);
		$http->method('get')->willThrowException(new \RuntimeException('cURL error 6: could not resolve ' . $url));
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($http);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppVersion')->willReturn('1.0.0');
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

		$this->assertNull((new JsonFetcher($service, $apps, $logger))->get($url));
	}
}
