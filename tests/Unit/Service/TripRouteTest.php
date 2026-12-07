<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Exception\NoRoute;
use OCA\Tripbook\Http\OsrmClient;
use OCA\Tripbook\Service\Distance;
use OCA\Tripbook\Service\StopPosition;
use OCA\Tripbook\Service\TripRoute;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class TripRouteTest extends TestCase {
	private const array REYKJAVIK = [64.1355, -21.8954];
	private const array VIK = [63.4186, -19.0060];
	private const array HOFN = [64.2539, -15.2082];
	private const array MADRID = [40.4168, -3.7038];

	private OsrmClient&MockObject $osrm;
	/** @var array<string, mixed> */
	private array $stored = [];

	protected function setUp(): void {
		$this->osrm = $this->createMock(OsrmClient::class);
	}

	private function route(): TripRoute {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => $this->stored[$key] ?? null);
		$cache->method('set')->willReturnCallback(function (string $key, mixed $value): bool {
			$this->stored[$key] = $value;
			return true;
		});
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);
		return new TripRoute($this->osrm, $factory);
	}

	/**
	 * @param array{float, float} ...$positions
	 * @return list<StopPosition>
	 */
	private static function stops(array ...$positions): array {
		return array_map(static fn (array $position, int $index): StopPosition => new StopPosition('stop-' . $index, $position[0], $position[1]), $positions, array_keys($positions));
	}

	/** @param array{float, float} ...$positions as longitude, latitude */
	private static function straight(array ...$positions): array {
		return ['kind' => 'straight', 'coordinates' => array_map(static fn (array $position): array => [$position[1], $position[0]], $positions)];
	}

	public function testFewerThanTwoStopsHaveNoRoute(): void {
		$this->osrm->expects($this->never())->method('line');

		$this->assertSame(['distanceM' => 0, 'segments' => [], 'legs' => []], $this->route()->between([]));
		$this->assertSame(['distanceM' => 0, 'segments' => [], 'legs' => []], $this->route()->between(self::stops(self::VIK)));
	}

	public function testTheRoadGoesThroughTheStopsInOneRequest(): void {
		$line = [[-21.9, 64.1], [-19.0, 63.4], [-15.2, 64.3]];
		$this->osrm->expects($this->once())->method('line')
			->with([self::REYKJAVIK, self::VIK, self::HOFN])
			->willReturn([
				'distanceM' => 442_000,
				'coordinates' => $line,
				'legs' => [
					['distanceM' => 187_000, 'durationS' => 7_800],
					['distanceM' => 255_000, 'durationS' => 10_200],
				],
			]);

		$this->assertSame(
			[
				'distanceM' => 442_000,
				'segments' => [['kind' => 'road', 'coordinates' => $line]],
				'legs' => [
					['fromStopId' => 'stop-0', 'toStopId' => 'stop-1', 'kind' => 'road', 'distanceM' => 187_000, 'durationS' => 7_800],
					['fromStopId' => 'stop-1', 'toStopId' => 'stop-2', 'kind' => 'road', 'distanceM' => 255_000, 'durationS' => 10_200],
				],
			],
			$this->route()->between(self::stops(self::REYKJAVIK, self::VIK, self::HOFN)),
		);
	}

	public function testAFlightIsAStraightLegBetweenTheRoadsBeforeAndAfterIt(): void {
		$road = ['distanceM' => 190_000, 'coordinates' => [[-21.9, 64.1], [-19.0, 63.4]], 'legs' => [['distanceM' => 190_000, 'durationS' => 7_500]]];
		$this->osrm->expects($this->once())->method('line')->with([self::REYKJAVIK, self::VIK])->willReturn($road);

		$route = $this->route()->between(self::stops(self::MADRID, self::REYKJAVIK, self::VIK));

		$this->assertSame([self::straight(self::MADRID, self::REYKJAVIK), ['kind' => 'road', 'coordinates' => $road['coordinates']]], $route['segments']);
		$this->assertEqualsWithDelta(2_890_000 + 190_000, $route['distanceM'], 10_000);
		$this->assertSame('straight', $route['legs'][0]['kind']);
		$this->assertNull($route['legs'][0]['durationS']);
		$this->assertSame(['fromStopId' => 'stop-1', 'toStopId' => 'stop-2', 'kind' => 'road', 'distanceM' => 190_000, 'durationS' => 7_500], $route['legs'][1]);
	}

	public function testStopsThatNoRoadJoinsAreJoinedByStraightLegs(): void {
		$this->osrm->method('line')->willThrowException(new NoRoute());

		$route = $this->route()->between(self::stops(self::REYKJAVIK, self::VIK, self::HOFN));

		$this->assertSame([self::straight(self::REYKJAVIK, self::VIK, self::HOFN)], $route['segments']);
		$straightMetres = Distance::metres(...self::REYKJAVIK, ...self::VIK) + Distance::metres(...self::VIK, ...self::HOFN);
		$this->assertSame((int)round($straightMetres), $route['distanceM']);
	}

	public function testStopsOnTheSameSpotAreOnePointOfTheRoute(): void {
		$this->osrm->expects($this->once())->method('line')->with([self::REYKJAVIK, self::VIK])->willReturn(['distanceM' => 1, 'coordinates' => [[0.0, 0.0], [1.0, 1.0]], 'legs' => [['distanceM' => 1, 'durationS' => 10]]]);

		$route = $this->route()->between(self::stops(self::REYKJAVIK, self::REYKJAVIK, self::VIK, self::VIK));
		$this->assertSame([
			['fromStopId' => 'stop-0', 'toStopId' => 'stop-1', 'kind' => 'road', 'distanceM' => 0, 'durationS' => 0],
			['fromStopId' => 'stop-1', 'toStopId' => 'stop-2', 'kind' => 'road', 'distanceM' => 1, 'durationS' => 10],
			['fromStopId' => 'stop-2', 'toStopId' => 'stop-3', 'kind' => 'road', 'distanceM' => 0, 'durationS' => 0],
		], $route['legs']);
	}

	public function testALongTripIsAskedInSeveralRequestsThatShareTheirEnds(): void {
		$positions = [];
		for ($i = 0; $i <= TripRoute::MAX_POINTS_PER_REQUEST; $i++) {
			$positions[] = [64.0, -22.0 + $i / 100];
		}
		$asked = [];
		$this->osrm->method('line')->willReturnCallback(function (array $points) use (&$asked): array {
			$asked[] = $points;
			return ['distanceM' => 1_000, 'coordinates' => [[0.0, 0.0], [1.0, 1.0]], 'legs' => []];
		});

		$route = $this->route()->between(self::stops(...$positions));

		$this->assertSame([TripRoute::MAX_POINTS_PER_REQUEST, 2], array_map(count(...), $asked));
		$this->assertSame($asked[0][TripRoute::MAX_POINTS_PER_REQUEST - 1], $asked[1][0]);
		$this->assertSame(2_000, $route['distanceM']);
	}

	public function testARouteIsRememberedButNotOneDrawnWhileTheServiceWasDown(): void {
		$road = ['distanceM' => 190_000, 'coordinates' => [[-21.9, 64.1], [-19.0, 63.4]], 'legs' => [['distanceM' => 190_000, 'durationS' => 7_500]]];
		$this->osrm->expects($this->exactly(2))->method('line')->willReturnOnConsecutiveCalls(null, $road);
		$stops = self::stops(self::REYKJAVIK, self::VIK);
		$route = $this->route();

		$this->assertSame([self::straight(self::REYKJAVIK, self::VIK)], $route->between($stops)['segments']);
		$this->assertSame('road', $route->between($stops)['segments'][0]['kind']);
		$this->assertSame('road', $route->between($stops)['segments'][0]['kind']);
	}
}
