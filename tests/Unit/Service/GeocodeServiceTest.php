<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\Http\JsonFetcher;
use OCA\Tripbook\Http\NominatimClient;
use OCA\Tripbook\Http\RequestPace;
use OCA\Tripbook\Service\GeocodeService;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class GeocodeServiceTest extends TestCase {
	private const string BODY = '[{"lat":"40.4168","lon":"-3.7038","display_name":"Madrid, Spain","other":1},{"lat":"40.4170","lon":"-3.7040","display_name":"Madrid,  Spain"},{"lat":"x","lon":"1","display_name":"bad"}]';

	/** @var array<string, mixed> */
	private array $stored = [];
	/** @var list<int> */
	private array $ttls = [];

	private function service(IClient $http): GeocodeService {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => $this->stored[$key] ?? null);
		$cache->method('set')->willReturnCallback(function (string $key, mixed $value, int $ttl = 0): bool {
			$this->stored[$key] = $value;
			$this->ttls[] = $ttl;
			return true;
		});
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($http);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppVersion')->willReturn('1.0.0');
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('https://nominatim.example.org');
		$nominatim = new NominatimClient(new JsonFetcher($service, $apps, new NullLogger()), $config, $this->createStub(RequestPace::class));
		return new GeocodeService($nominatim, $factory);
	}

	private function response(string $body): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getBody')->willReturn($body);
		return $response;
	}

	public function testCachesNormalizedQuery(): void {
		$http = $this->createMock(IClient::class);
		$http->expects($this->once())->method('get')
			->with(
				'https://nominatim.example.org/search?q=madrid+centro&format=jsonv2&limit=5',
				$this->callback(static fn (array $o): bool => $o['headers']['Accept-Language'] === 'es'),
			)
			->willReturn($this->response(self::BODY));
		$service = $this->service($http);

		$expected = [['lat' => 40.4168, 'lon' => -3.7038, 'label' => 'Madrid, Spain']];
		$this->assertSame($expected, $service->search('Madrid Centro', 'es'));
		$this->assertSame($expected, $service->search("  madrid \t  CENTRO ", 'es'));
		$this->assertSame([30 * 24 * 3600], $this->ttls);
	}

	public function testDeduplicatesPreExistingCachedEntries(): void {
		$http = $this->createMock(IClient::class);
		$http->expects($this->never())->method('get');
		$key = hash('sha256', "es\nmarienplatz");
		$this->stored[$key] = json_encode([
			['lat' => 48.1371, 'lon' => 11.5754, 'label' => 'Marienplatz, Munich'],
			['lat' => 48.1376, 'lon' => 11.5761, 'label' => 'Marienplatz,  Munich'],
		], JSON_THROW_ON_ERROR);
		$service = $this->service($http);

		$this->assertSame(
			[['lat' => 48.1371, 'lon' => 11.5754, 'label' => 'Marienplatz, Munich']],
			$service->search('Marienplatz', 'es'),
		);
	}

	public function testFailureIsNotCached(): void {
		$http = $this->createMock(IClient::class);
		$http->expects($this->exactly(2))->method('get')->willThrowException(new \RuntimeException('down'));
		$service = $this->service($http);
		for ($i = 0; $i < 2; $i++) {
			try {
				$service->search('Madrid');
				$this->fail('expected UpstreamFailed');
			} catch (UpstreamFailed) {
			}
		}
		$this->assertSame([], $this->stored);
	}

	public function testNamesAPointOnceForEveryPositionAboutTenMetresAround(): void {
		$http = $this->createMock(IClient::class);
		$http->expects($this->once())->method('get')
			->with('https://nominatim.example.org/reverse?lat=64.3104&lon=-20.3024&format=jsonv2&zoom=18&addressdetails=1', $this->anything())
			->willReturn($this->response('{"category":"tourism","name":"Geysir"}'));
		$service = $this->service($http);

		$this->assertSame('Geysir', $service->nameAt(64.31041, -20.30238, 'es'));
		$this->assertSame('Geysir', $service->nameAt(64.31039, -20.30242, 'es'));
		$this->assertSame([30 * 24 * 3600], $this->ttls);
	}

	public function testAPointWithoutANameIsRememberedTooButAFailureIsNot(): void {
		$http = $this->createMock(IClient::class);
		$http->expects($this->exactly(2))->method('get')->willReturnOnConsecutiveCalls(
			$this->throwException(new \RuntimeException('down')),
			$this->response('{"error":"Unable to geocode"}'),
		);
		$service = $this->service($http);

		try {
			$service->nameAt(60.0, -30.0);
			$this->fail('expected UpstreamFailed');
		} catch (UpstreamFailed) {
		}
		$this->assertSame('', $service->nameAt(60.0, -30.0));
		$this->assertSame('', $service->nameAt(60.0, -30.0));
	}
}
