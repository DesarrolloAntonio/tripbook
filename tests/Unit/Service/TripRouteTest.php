<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Service;

use OCA\Tripbook\Db\TripRouteStore;
use OCA\Tripbook\Exception\NoRoute;
use OCA\Tripbook\Http\OsrmClient;
use OCA\Tripbook\Service\Distance;
use OCA\Tripbook\Service\StopPosition;
use OCA\Tripbook\Service\TripRoute;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class TripRouteTest extends TestCase {
	private const array REYKJAVIK = [64.1355, -21.8954];
	private const array VIK = [63.4186, -19.0060];
	private const array HOFN = [64.2539, -15.2082];
	private const array MADRID = [40.4168, -3.7038];
	private const array SEVILLE_CATHEDRAL = [37.3861, -5.9931];
	private const array SEVILLE_ALCAZAR = [37.3831, -5.9903];
	private const array SEVILLE_PLAZA_ESPANA = [37.3772, -5.9869];
	private const array CORDOBA = [37.8882, -4.7794];

	private const string USER_ID = 'tester';
	private const string TRIP_ID = '019b0000-0000-7000-8000-000000000001';

	private OsrmClient&MockObject $osrm;
	/** @var array<string, array{pointsHash: string, route: array{distanceM: int, segments: list<array{kind: string, coordinates: list<array{float, float}>}>, legs: list<array{kind: string, distanceM: int, durationS: ?int}>}}> */
	private array $stored = [];

	protected function setUp(): void {
		$this->osrm = $this->createMock(OsrmClient::class);
	}

	private function route(): TripRoute {
		$store = $this->createMock(TripRouteStore::class);
		$store->method('find')->willReturnCallback(function (string $userId, string $tripId, string $scope, string $pointsHash): ?array {
			$entry = $this->stored[$userId . '|' . $tripId . '|' . $scope] ?? null;
			return $entry !== null && $entry['pointsHash'] === $pointsHash ? $entry['route'] : null;
		});
		$store->method('save')->willReturnCallback(function (string $userId, string $tripId, string $scope, string $pointsHash, array $route): void {
			$this->stored[$userId . '|' . $tripId . '|' . $scope] = ['pointsHash' => $pointsHash, 'route' => $route];
		});
		return new TripRoute($this->osrm, $store);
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

		$this->assertSame(['distanceM' => 0, 'segments' => [], 'legs' => []], $this->route()->between(self::USER_ID, self::TRIP_ID, []));
		$this->assertSame(['distanceM' => 0, 'segments' => [], 'legs' => []], $this->route()->between(self::USER_ID, self::TRIP_ID, self::stops(self::VIK)));
		$this->assertSame([], $this->stored, 'routes with fewer than two points are not stored');
	}

	public function testTheRoadGoesThroughTheStopsInOneRequest(): void {
		$line = [[-21.9, 64.1], [-19.0, 63.4], [-15.2, 64.3]];
		$this->osrm->expects($this->once())->method('line')
			->with([self::REYKJAVIK, self::VIK, self::HOFN], OsrmClient::PROFILE_DRIVING)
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
			$this->route()->between(self::USER_ID, self::TRIP_ID, self::stops(self::REYKJAVIK, self::VIK, self::HOFN)),
		);
	}

	public function testAFlightIsAStraightLegBetweenTheRoadsBeforeAndAfterIt(): void {
		$road = ['distanceM' => 190_000, 'coordinates' => [[-21.9, 64.1], [-19.0, 63.4]], 'legs' => [['distanceM' => 190_000, 'durationS' => 7_500]]];
		$this->osrm->expects($this->once())->method('line')->with([self::REYKJAVIK, self::VIK], OsrmClient::PROFILE_DRIVING)->willReturn($road);

		$route = $this->route()->between(self::USER_ID, self::TRIP_ID, self::stops(self::MADRID, self::REYKJAVIK, self::VIK));

		$this->assertSame([self::straight(self::MADRID, self::REYKJAVIK), ['kind' => 'road', 'coordinates' => $road['coordinates']]], $route['segments']);
		$this->assertEqualsWithDelta(2_890_000 + 190_000, $route['distanceM'], 10_000);
		$this->assertSame('straight', $route['legs'][0]['kind']);
		$this->assertNull($route['legs'][0]['durationS']);
		$this->assertSame(['fromStopId' => 'stop-1', 'toStopId' => 'stop-2', 'kind' => 'road', 'distanceM' => 190_000, 'durationS' => 7_500], $route['legs'][1]);
	}

	public function testStopsThatNoRoadJoinsAreJoinedByStraightLegs(): void {
		$this->osrm->method('line')->willThrowException(new NoRoute());

		$route = $this->route()->between(self::USER_ID, self::TRIP_ID, self::stops(self::REYKJAVIK, self::VIK, self::HOFN));

		$this->assertSame([self::straight(self::REYKJAVIK, self::VIK, self::HOFN)], $route['segments']);
		$straightMetres = Distance::metres(...self::REYKJAVIK, ...self::VIK) + Distance::metres(...self::VIK, ...self::HOFN);
		$this->assertSame((int)round($straightMetres), $route['distanceM']);
	}

	public function testStopsOnTheSameSpotAreOnePointOfTheRoute(): void {
		$this->osrm->expects($this->once())->method('line')->with([self::REYKJAVIK, self::VIK], OsrmClient::PROFILE_DRIVING)->willReturn(['distanceM' => 1, 'coordinates' => [[0.0, 0.0], [1.0, 1.0]], 'legs' => [['distanceM' => 1, 'durationS' => 10]]]);

		$route = $this->route()->between(self::USER_ID, self::TRIP_ID, self::stops(self::REYKJAVIK, self::REYKJAVIK, self::VIK, self::VIK));
		$this->assertSame([
			['fromStopId' => 'stop-0', 'toStopId' => 'stop-1', 'kind' => 'road', 'distanceM' => 0, 'durationS' => 0],
			['fromStopId' => 'stop-1', 'toStopId' => 'stop-2', 'kind' => 'road', 'distanceM' => 1, 'durationS' => 10],
			['fromStopId' => 'stop-2', 'toStopId' => 'stop-3', 'kind' => 'road', 'distanceM' => 0, 'durationS' => 0],
		], $route['legs']);
	}

	public function testALongTripIsAskedInSeveralRequestsThatShareTheirEnds(): void {
		$positions = [];
		for ($i = 0; $i <= TripRoute::MAX_POINTS_PER_REQUEST; $i++) {
			$positions[] = [64.0, -22.0 + $i / 10];
		}
		$asked = [];
		$this->osrm->method('line')->willReturnCallback(function (array $points, string $profile) use (&$asked): array {
			$asked[] = [$profile, $points];
			return ['distanceM' => 1_000, 'coordinates' => [[0.0, 0.0], [1.0, 1.0]], 'legs' => []];
		});

		$route = $this->route()->between(self::USER_ID, self::TRIP_ID, self::stops(...$positions));

		$this->assertSame([OsrmClient::PROFILE_DRIVING, OsrmClient::PROFILE_DRIVING], array_column($asked, 0));
		$this->assertSame([TripRoute::MAX_POINTS_PER_REQUEST, 2], array_map(static fn (array $call): int => count($call[1]), $asked));
		$this->assertSame($asked[0][1][TripRoute::MAX_POINTS_PER_REQUEST - 1], $asked[1][1][0]);
		$this->assertSame(2_000, $route['distanceM']);
	}

	public function testNearbyStopsAreRoutedOnFootAndMixedWithDrivingSegments(): void {
		$walkCoords = [[-5.9931, 37.3861], [-5.9903, 37.3831], [-5.9869, 37.3772]];
		$driveCoords = [[-5.9869, 37.3772], [-4.7794, 37.8882]];
		$calls = [];
		$this->osrm->expects($this->exactly(2))->method('line')
			->willReturnCallback(function (array $points, string $profile) use (&$calls, $walkCoords, $driveCoords): array {
				$calls[] = [$profile, $points];
				if ($profile === OsrmClient::PROFILE_FOOT) {
					return [
						'distanceM' => 1_550,
						'coordinates' => $walkCoords,
						'legs' => [
							['distanceM' => 650, 'durationS' => 520],
							['distanceM' => 900, 'durationS' => 720],
						],
					];
				}
				return [
					'distanceM' => 140_000,
					'coordinates' => $driveCoords,
					'legs' => [['distanceM' => 140_000, 'durationS' => 5_400]],
				];
			});

		$route = $this->route()->between(self::USER_ID, self::TRIP_ID, self::stops(
			self::SEVILLE_CATHEDRAL,
			self::SEVILLE_ALCAZAR,
			self::SEVILLE_PLAZA_ESPANA,
			self::CORDOBA,
		));

		$this->assertSame([
			[OsrmClient::PROFILE_FOOT, [self::SEVILLE_CATHEDRAL, self::SEVILLE_ALCAZAR, self::SEVILLE_PLAZA_ESPANA]],
			[OsrmClient::PROFILE_DRIVING, [self::SEVILLE_PLAZA_ESPANA, self::CORDOBA]],
		], $calls);
		$this->assertSame(141_550, $route['distanceM']);
		$this->assertSame([
			['kind' => 'foot', 'coordinates' => $walkCoords],
			['kind' => 'road', 'coordinates' => $driveCoords],
		], $route['segments']);
		$this->assertSame([
			['fromStopId' => 'stop-0', 'toStopId' => 'stop-1', 'kind' => 'foot', 'distanceM' => 650, 'durationS' => 520],
			['fromStopId' => 'stop-1', 'toStopId' => 'stop-2', 'kind' => 'foot', 'distanceM' => 900, 'durationS' => 720],
			['fromStopId' => 'stop-2', 'toStopId' => 'stop-3', 'kind' => 'road', 'distanceM' => 140_000, 'durationS' => 5_400],
		], $route['legs']);
	}

	public function testWalkingFallsBackToDrivingOnNoRouteAndCaches(): void {
		$drive = ['distanceM' => 1_200, 'coordinates' => [[-5.9931, 37.3861], [-5.9903, 37.3831]], 'legs' => [['distanceM' => 1_200, 'durationS' => 180]]];
		$this->osrm->expects($this->exactly(2))->method('line')
			->willReturnCallback(static function (array $points, string $profile) use ($drive): array {
				if ($profile === OsrmClient::PROFILE_FOOT) {
					throw new NoRoute();
				}
				return $drive;
			});

		$stops = self::stops(self::SEVILLE_CATHEDRAL, self::SEVILLE_ALCAZAR);
		$service = $this->route();
		$first = $service->between(self::USER_ID, self::TRIP_ID, $stops);
		$second = $service->between(self::USER_ID, self::TRIP_ID, $stops);

		$this->assertSame('road', $first['segments'][0]['kind']);
		$this->assertSame('road', $first['legs'][0]['kind']);
		$this->assertSame($first, $second);
	}

	public function testWalkingStopsAskingAndDoesNotCacheWhenFootServiceIsDown(): void {
		$walk = ['distanceM' => 650, 'coordinates' => [[-5.9931, 37.3861], [-5.9903, 37.3831]], 'legs' => [['distanceM' => 650, 'durationS' => 520]]];
		$this->osrm->expects($this->exactly(2))->method('line')
			->with([self::SEVILLE_CATHEDRAL, self::SEVILLE_ALCAZAR], OsrmClient::PROFILE_FOOT)
			->willReturnOnConsecutiveCalls(null, $walk);

		$stops = self::stops(self::SEVILLE_CATHEDRAL, self::SEVILLE_ALCAZAR);
		$service = $this->route();

		$this->assertSame('straight', $service->between(self::USER_ID, self::TRIP_ID, $stops)['segments'][0]['kind']);
		$this->assertSame('foot', $service->between(self::USER_ID, self::TRIP_ID, $stops)['segments'][0]['kind']);
		// Now stored: no 3rd OSRM call.
		$this->assertSame('foot', $service->between(self::USER_ID, self::TRIP_ID, $stops)['segments'][0]['kind']);
	}

	public function testCircuitBreakerStopsAfterFirstFailureAndReusesSavedStretches(): void {
		// 3 stretches: walk (Seville Cathedral -> Alcazar), drive (Alcazar -> Cordoba), drive (Cordoba -> Madrid).
		$walk = ['distanceM' => 650, 'coordinates' => [[-5.9931, 37.3861], [-5.9903, 37.3831]], 'legs' => [['distanceM' => 650, 'durationS' => 520]]];
		$drive = ['distanceM' => 140_000, 'coordinates' => [[-5.9903, 37.3831], [-4.7794, 37.8882]], 'legs' => [['distanceM' => 140_000, 'durationS' => 5_400]]];
		// Stretch 0 (foot) -> walk; Stretch 1 (road) -> null (service down); Stretch 2 (foot) -> skipped by circuit breaker!
		// On the 2nd call: Stretch 0 is reused from partial cache (0 calls), Stretch 1 -> drive, Stretch 2 -> walk.
		$calls = [];
		$this->osrm->expects($this->exactly(4))->method('line')
			->willReturnCallback(function (array $points, string $profile) use (&$calls, $walk, $drive): ?array {
				$calls[] = $profile;
				if (count($calls) === 1) {
					return $walk;
				}
				if (count($calls) === 2) {
					return null;
				}
				return $profile === OsrmClient::PROFILE_DRIVING ? $drive : $walk;
			});

		// Use 4 stops forming 3 stretches: foot, road, foot.
		$madridNear = [40.4180, -3.7020];
		$stops = self::stops(self::SEVILLE_CATHEDRAL, self::SEVILLE_ALCAZAR, self::CORDOBA, self::MADRID, $madridNear);
		$service = $this->route();

		// First attempt: resolves stretch 0 (foot), fails on stretch 1 (road), skips stretch 2 (foot)!
		$partial = $service->between(self::USER_ID, self::TRIP_ID, $stops);
		$this->assertSame([OsrmClient::PROFILE_FOOT, OsrmClient::PROFILE_DRIVING], $calls);
		$this->assertSame(['foot', 'straight', 'straight'], array_column($partial['segments'], 'kind'));
		// cachedBetween returns null while partial so public pages still complete the route later.
		$this->assertNull($service->cachedBetween(self::USER_ID, self::TRIP_ID, $stops));

		// Second attempt: reuses stretch 0 (no foot call for stretch 0!), resolves stretches 1 and 2.
		$complete = $service->between(self::USER_ID, self::TRIP_ID, $stops);
		$this->assertSame([OsrmClient::PROFILE_FOOT, OsrmClient::PROFILE_DRIVING, OsrmClient::PROFILE_DRIVING, OsrmClient::PROFILE_FOOT], $calls);
		$this->assertSame(['foot', 'road', 'foot'], array_column($complete['segments'], 'kind'));
		// Now cachedBetween returns the complete route with 0 additional OSRM calls.
		$this->assertSame($complete, $service->cachedBetween(self::USER_ID, self::TRIP_ID, $stops));
	}

	public function testCachedBetweenNeverCallsOsrmWhenUncached(): void {
		$this->osrm->expects($this->never())->method('line');
		$service = $this->route();

		$this->assertNull($service->cachedBetween(self::USER_ID, self::TRIP_ID, self::stops(self::REYKJAVIK, self::VIK)));
		$this->assertSame(['distanceM' => 0, 'segments' => [], 'legs' => []], $service->cachedBetween(self::USER_ID, self::TRIP_ID, self::stops(self::REYKJAVIK)));
	}

	public function testARouteIsRememberedButNotOneDrawnWhileTheServiceWasDown(): void {
		$road = ['distanceM' => 190_000, 'coordinates' => [[-21.9, 64.1], [-19.0, 63.4]], 'legs' => [['distanceM' => 190_000, 'durationS' => 7_500]]];
		$this->osrm->expects($this->exactly(2))->method('line')->willReturnOnConsecutiveCalls(null, $road);
		$stops = self::stops(self::REYKJAVIK, self::VIK);
		$route = $this->route();

		$this->assertSame([self::straight(self::REYKJAVIK, self::VIK)], $route->between(self::USER_ID, self::TRIP_ID, $stops)['segments']);
		$this->assertSame('road', $route->between(self::USER_ID, self::TRIP_ID, $stops)['segments'][0]['kind']);
		$this->assertSame('road', $route->between(self::USER_ID, self::TRIP_ID, $stops)['segments'][0]['kind']);
	}

	public function testRoutesThroughChronologicalPhotoWaypointsCollapsingCloseOnesAndKeepsInterStopLegOnly(): void {
		$cathedral = self::SEVILLE_CATHEDRAL;
		// ~15 m away from Cathedral: must be collapsed (< 50 m).
		$cathedralNearby = [37.3862, -5.9930];
		$alcazar = self::SEVILLE_ALCAZAR;
		$plazaEspana = self::SEVILLE_PLAZA_ESPANA;
		$coords = [[-5.9931, 37.3861], [-5.9903, 37.3831], [-5.9869, 37.3772]];

		$this->osrm->expects($this->once())->method('line')
			->with([$cathedral, $alcazar, $plazaEspana], OsrmClient::PROFILE_FOOT)
			->willReturn([
				'distanceM' => 1_550,
				'coordinates' => $coords,
				'legs' => [
					['distanceM' => 650, 'durationS' => 520],
					['distanceM' => 900, 'durationS' => 720],
				],
			]);

		// Stop 1 walked from Cathedral -> Alcazar (with a nearby photo collapsed); Stop 2 begins at Plaza de Espana.
		$route = $this->route()->between(self::USER_ID, self::TRIP_ID, [
			new StopPosition('stop-1', $cathedral[0], $cathedral[1], [$cathedral, $cathedralNearby, $alcazar]),
			new StopPosition('stop-2', $plazaEspana[0], $plazaEspana[1]),
		]);

		$this->assertSame(1_550, $route['distanceM']);
		$this->assertSame([['kind' => 'foot', 'coordinates' => $coords]], $route['segments']);
		// Inter-stop leg is strictly Alcazar -> Plaza de Espana (900 m / 720 s), NOT summing Cathedral -> Alcazar.
		$this->assertSame([
			['fromStopId' => 'stop-1', 'toStopId' => 'stop-2', 'kind' => 'foot', 'distanceM' => 900, 'durationS' => 720],
		], $route['legs']);
	}

	public function testSingleStopWithSpreadOutPhotosStillDrawsTheWalk(): void {
		$coords = [[-5.9931, 37.3861], [-5.9903, 37.3831]];
		$this->osrm->expects($this->once())->method('line')
			->with([self::SEVILLE_CATHEDRAL, self::SEVILLE_ALCAZAR], OsrmClient::PROFILE_FOOT)
			->willReturn([
				'distanceM' => 650,
				'coordinates' => $coords,
				'legs' => [['distanceM' => 650, 'durationS' => 520]],
			]);

		$route = $this->route()->between(self::USER_ID, self::TRIP_ID, [
			new StopPosition('stop-1', self::SEVILLE_CATHEDRAL[0], self::SEVILLE_CATHEDRAL[1], [self::SEVILLE_CATHEDRAL, self::SEVILLE_ALCAZAR]),
		]);

		$this->assertSame(650, $route['distanceM']);
		$this->assertSame([['kind' => 'foot', 'coordinates' => $coords]], $route['segments']);
		$this->assertSame([], $route['legs']);
	}

	public function testStoredOrStraightDistanceUsesStoredWhenHashMatchesAndFallsBackOtherwise(): void {
		$road = ['distanceM' => 190_000, 'coordinates' => [[-21.9, 64.1], [-19.0, 63.4]], 'legs' => [['distanceM' => 190_000, 'durationS' => 7_500]]];
		$this->osrm->expects($this->once())->method('line')->willReturn($road);
		$stops = self::stops(self::REYKJAVIK, self::VIK);
		$service = $this->route();

		$service->between(self::USER_ID, self::TRIP_ID, $stops);
		$saved = $this->stored[self::USER_ID . '|' . self::TRIP_ID . '|' . TripRouteStore::SCOPE_FULL];
		$storedEntry = ['pointsHash' => $saved['pointsHash'], 'distanceM' => $saved['route']['distanceM']];

		$this->assertSame(['distanceM' => 190_000, 'estimated' => false], $service->storedOrStraightDistanceM($stops, $storedEntry));

		$stale = $service->storedOrStraightDistanceM(self::stops(self::REYKJAVIK, self::HOFN), $storedEntry);
		$this->assertNotNull($stale);
		$this->assertTrue($stale['estimated']);
		$this->assertNotSame(190_000, $stale['distanceM']);

		$missing = $service->storedOrStraightDistanceM($stops, null);
		$this->assertNotNull($missing);
		$this->assertTrue($missing['estimated']);

		$this->assertNull($service->storedOrStraightDistanceM(self::stops(self::VIK), $storedEntry));
	}
}
