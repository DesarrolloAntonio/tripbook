<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Service;

use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Db\TripRouteStore;
use OCA\Tripbook\Db\TripShareRepository;
use OCA\Tripbook\Db\UserStateRepository;
use OCA\Tripbook\Http\OsrmClient;
use OCA\Tripbook\Service\PublicTripReader;
use OCA\Tripbook\Service\SettingsService;
use OCA\Tripbook\Service\StopPositions;
use OCA\Tripbook\Service\TripPhotos;
use OCA\Tripbook\Service\TripRoute;
use OCA\Tripbook\Service\TripShares;
use OCA\Tripbook\Service\TripStats;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\RowStamper;
use OCA\Tripbook\Sync\Uuid;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class TripRoutePersistenceTest extends TestCase {
	private const array REYKJAVIK = [64.1466, -21.9426];
	private const array GEYSIR = [64.3104, -20.3024];
	private const array VIK = [63.4186, -19.0060];
	private const array HOFN = [64.2539, -15.2082];

	private IDBConnection $db;
	private EntityWriter $writer;
	private TripRouteStore $store;
	private string $userId;
	private string $otherUserId;

	protected function setUp(): void {
		$this->db = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$this->store = Server::get(TripRouteStore::class);
		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'route-persist-' . $suffix;
		$this->otherUserId = 'route-persist-other-' . $suffix;
	}

	protected function tearDown(): void {
		while ($this->db->inTransaction()) {
			$this->db->rollBack();
		}
		foreach (['tripbook_trip_routes', 'tripbook_trip_shares', 'tripbook_trip_photos', 'tripbook_stops', 'tripbook_trips', 'tripbook_places', 'tripbook_users'] as $table) {
			$qb = $this->db->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->in('user_id', $qb->createNamedParameter([$this->userId, $this->otherUserId], IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
	}

	private function createTrip(string $name): string {
		$tripId = Uuid::v7();
		$result = $this->writer->apply($this->userId, new Mutation(EntityType::Trip->value, $tripId, Mutation::UPSERT, null, ['name' => $name]));
		$this->assertSame(ApplyResult::APPLIED, $result->status);
		return $tripId;
	}

	/** @param array{float, float} $coords */
	private function addStopWithPhoto(string $tripId, string $name, string $takenAt, array $coords): string {
		$stopId = Uuid::v7();
		$result = $this->writer->apply($this->userId, new Mutation(EntityType::Stop->value, $stopId, Mutation::UPSERT, null, [
			'tripId' => $tripId,
			'name' => $name,
		]));
		$this->assertSame(ApplyResult::APPLIED, $result->status);

		$photo = new TripPhoto();
		$photo->id = Uuid::v7();
		$photo->userId = $this->userId;
		$photo->tripId = $tripId;
		$photo->stopId = $stopId;
		$photo->externalSource = TripPhoto::EXTERNAL_IMMICH;
		$photo->externalId = 'ext-' . bin2hex(random_bytes(4));
		$photo->takenAt = $takenAt;
		$photo->latitude = $coords[0];
		$photo->longitude = $coords[1];
		Server::get(RowStamper::class)->stamp($photo, 10, ['tripId', 'externalSource', 'externalId', 'takenAt', 'latitude', 'longitude', 'stopId']);
		Server::get(TripPhotoRepository::class)->insert($photo);
		return $stopId;
	}

	/** @return list<array{scope: string, points_hash: string, distance_m: int}> */
	private function rowsForTrip(string $tripId, ?string $userId = null): array {
		$qb = $this->db->getQueryBuilder();
		$result = $qb->select('scope', 'points_hash', 'distance_m')
			->from(TripRouteStore::TABLE)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId ?? $this->userId)))
			->andWhere($qb->expr()->eq('trip_id', $qb->createNamedParameter($tripId)))
			->orderBy('scope')
			->executeQuery();
		/** @var list<array{scope: string, points_hash: string, distance_m: int|numeric-string}> $rows */
		$rows = $result->fetchAll();
		$result->closeCursor();
		return array_map(
			static fn (array $r): array => ['scope' => $r['scope'], 'points_hash' => $r['points_hash'], 'distance_m' => (int)$r['distance_m']],
			$rows,
		);
	}

	private function publicReader(TripRoute $tripRoute): PublicTripReader {
		return new PublicTripReader(
			Server::get(TripShareRepository::class),
			Server::get(TripRepository::class),
			Server::get(StopRepository::class),
			Server::get(TripPhotoRepository::class),
			Server::get(PlaceRepository::class),
			Server::get(UserStateRepository::class),
			$tripRoute,
			Server::get(TripPhotos::class),
		);
	}

	public function testDeletingATripRemovesItsRoutesAndKeepsOtherTrips(): void {
		$tripA = $this->createTrip('Nordic Coast');
		$tripB = $this->createTrip('Highland Trail');
		$sample = ['distanceM' => 98_000, 'segments' => [['kind' => 'road', 'coordinates' => [[-21.9, 64.1], [-20.3, 64.3]]]], 'legs' => []];

		$this->store->save($this->userId, $tripA, TripRouteStore::SCOPE_FULL, str_repeat('a', 64), $sample);
		$this->store->save($this->userId, $tripA, TripRouteStore::scope('2026-07-10'), str_repeat('b', 64), $sample);
		$this->store->save($this->userId, $tripA, TripRouteStore::SCOPE_PUBLIC_FULL, str_repeat('c', 64), $sample);
		$this->store->save($this->userId, $tripB, TripRouteStore::SCOPE_FULL, str_repeat('d', 64), $sample);

		$deleted = $this->writer->apply($this->userId, new Mutation(EntityType::Trip->value, $tripA, Mutation::DELETE, null, []));
		$this->assertSame(ApplyResult::APPLIED, $deleted->status);

		$this->assertSame([], $this->rowsForTrip($tripA));
		$this->assertCount(1, $this->rowsForTrip($tripB));
	}

	public function testPrivateAndPublicRoutesStayIsolatedAndNeverLeakHomeNearPoints(): void {
		$tripId = $this->createTrip('Glacier Ring');
		$this->addStopWithPhoto($tripId, 'Home Base', '2026-08-01T09:00:00', self::REYKJAVIK);
		$this->addStopWithPhoto($tripId, 'Geysir', '2026-08-01T12:00:00', self::GEYSIR);
		$this->addStopWithPhoto($tripId, 'Vik', '2026-08-02T11:00:00', self::VIK);

		// Owner sets home at Reykjavik so the public share omits the first stop.
		Server::get(SettingsService::class)->update($this->userId, [
			'home' => ['lat' => self::REYKJAVIK[0], 'lon' => self::REYKJAVIK[1], 'label' => 'Home'],
		]);
		$share = Server::get(TripShares::class)->create($this->userId, $tripId);

		$asked = [];
		$osrm = $this->createMock(OsrmClient::class);
		$osrm->expects($this->exactly(2))->method('line')
			->willReturnCallback(static function (array $points) use (&$asked): array {
				$asked[] = $points;
				$distance = count($points) === 3 ? 280_000 : 145_000;
				return [
					'distanceM' => $distance,
					'coordinates' => array_map(static fn (array $p): array => [$p[1], $p[0]], $points),
					'legs' => array_fill(0, count($points) - 1, ['distanceM' => (int)($distance / (count($points) - 1)), 'durationS' => 3_600]),
				];
			});

		$tripRoute = new TripRoute($osrm, $this->store);
		$photos = Server::get(TripPhotoRepository::class)->findLiveByTrip($this->userId, $tripId);
		$stops = Server::get(StopRepository::class)->findLiveByTrip($this->userId, $tripId);

		// Private full route covers all 3 stops (280 km).
		$privateRoute = $tripRoute->between($this->userId, $tripId, StopPositions::of($photos, null, $stops, []));
		$this->assertSame(280_000, $privateRoute['distanceM']);

		// Public share must NOT serve the private 280 km route; it routes only Geysir -> Vik (145 km).
		$reader = $this->publicReader($tripRoute);
		$publicRoute = $reader->route($share['token']);
		$this->assertNotNull($publicRoute);
		$this->assertSame(145_000, $publicRoute['distanceM']);
		$this->assertCount(2, $asked[1], 'public route requested only non-home stops');

		// Re-reading both private and public hits the persisted DB rows with zero extra OSRM calls.
		$this->assertSame(280_000, $tripRoute->between($this->userId, $tripId, StopPositions::of($photos, null, $stops, []))['distanceM']);
		$this->assertSame(145_000, $reader->route($share['token'])['distanceM'] ?? null);

		$rows = $this->rowsForTrip($tripId);
		$this->assertSame(['full', 'public:full'], array_column($rows, 'scope'));
		$this->assertNotSame($rows[0]['points_hash'], $rows[1]['points_hash']);
		$this->assertSame([280_000, 145_000], array_column($rows, 'distance_m'));

		// Public day route also stays isolated, and moving home replaces public routes without touching private full.
		$osrmDay = $this->createMock(OsrmClient::class);
		$osrmDay->expects($this->exactly(2))->method('line')->willReturnOnConsecutiveCalls(
			[
				'distanceM' => 145_000,
				'coordinates' => [[-20.3024, 64.3104], [-19.0060, 63.4186]],
				'legs' => [['distanceM' => 145_000, 'durationS' => 3_600]],
			],
			[
				'distanceM' => 275_000,
				'coordinates' => [[-21.9426, 64.1466], [-20.3024, 64.3104], [-19.0060, 63.4186]],
				'legs' => [
					['distanceM' => 130_000, 'durationS' => 3_200],
					['distanceM' => 145_000, 'durationS' => 3_600],
				],
			],
		);
		$tripRoute2 = new TripRoute($osrmDay, $this->store);
		$tripRoute2->between($this->userId, $tripId, StopPositions::of($photos, '2026-08-01', $stops, []), '2026-08-01', true);
		$this->assertSame(['full', 'public:day:2026-08-01', 'public:full'], array_column($this->rowsForTrip($tripId), 'scope'));

		// Owner moves home far away: public full points now change, pruning stale public:day:* while keeping private full intact.
		Server::get(SettingsService::class)->update($this->userId, [
			'home' => ['lat' => 35.6762, 'lon' => 139.6503, 'label' => 'Moved'],
		]);
		$afterMove = $this->publicReader($tripRoute2)->route($share['token']);
		$this->assertNotNull($afterMove);
		$this->assertSame(275_000, $afterMove['distanceM']);

		$rowsAfterMove = $this->rowsForTrip($tripId);
		$this->assertSame(['full', 'public:full'], array_column($rowsAfterMove, 'scope'));
		$this->assertSame([280_000, 275_000], array_column($rowsAfterMove, 'distance_m'));
	}

	public function testSummaryLoadsDistancesForAllTripsWithoutPerTripFallbackLoss(): void {
		$routedTrip = $this->createTrip('Routed Fjords');
		$this->addStopWithPhoto($routedTrip, 'Reykjavik', '2026-06-01T09:00:00', self::REYKJAVIK);
		$this->addStopWithPhoto($routedTrip, 'Vik', '2026-06-01T15:00:00', self::VIK);

		$unroutedTrip = $this->createTrip('Unrouted Highlands');
		$this->addStopWithPhoto($unroutedTrip, 'Geysir', '2026-06-10T09:00:00', self::GEYSIR);
		$this->addStopWithPhoto($unroutedTrip, 'Hofn', '2026-06-10T15:00:00', self::HOFN);

		$osrm = $this->createMock(OsrmClient::class);
		$osrm->expects($this->once())->method('line')->willReturn([
			'distanceM' => 195_000,
			'coordinates' => [[-21.9426, 64.1466], [-19.0060, 63.4186]],
			'legs' => [['distanceM' => 195_000, 'durationS' => 7_800]],
		]);
		$tripRoute = new TripRoute($osrm, $this->store);
		$photos = Server::get(TripPhotoRepository::class)->findLiveByTrip($this->userId, $routedTrip);
		$stops = Server::get(StopRepository::class)->findLiveByTrip($this->userId, $routedTrip);
		$tripRoute->between($this->userId, $routedTrip, StopPositions::of($photos, null, $stops, []));

		$stats = Server::get(TripStats::class)->of($this->userId);
		$byId = [];
		foreach ($stats['trips'] as $item) {
			$byId[$item['id']] = $item;
		}
		$this->assertSame(195_000, $byId[$routedTrip]['distanceM']);
		$this->assertFalse($byId[$routedTrip]['distanceEstimated']);
		$this->assertNotNull($byId[$unroutedTrip]['distanceM']);
		$this->assertTrue($byId[$unroutedTrip]['distanceEstimated']);
	}

	public function testChangingTripPointsInvalidatesSummaryAndReplacesStoredRowsWithoutAccumulating(): void {
		$tripId = $this->createTrip('South Coast');
		$this->addStopWithPhoto($tripId, 'Reykjavik', '2026-08-10T09:00:00', self::REYKJAVIK);
		$this->addStopWithPhoto($tripId, 'Geysir', '2026-08-10T14:00:00', self::GEYSIR);

		$osrm = $this->createMock(OsrmClient::class);
		$osrm->expects($this->exactly(4))->method('line')
			->willReturnCallback(static function (array $points): array {
				$distance = count($points) === 3 ? 390_000 : 120_000;
				return [
					'distanceM' => $distance,
					'coordinates' => array_map(static fn (array $p): array => [$p[1], $p[0]], $points),
					'legs' => array_fill(0, count($points) - 1, ['distanceM' => (int)($distance / (count($points) - 1)), 'durationS' => 3_000]),
				];
			});

		$tripRoute = new TripRoute($osrm, $this->store);
		$photosRepo = Server::get(TripPhotoRepository::class);
		$stopsRepo = Server::get(StopRepository::class);
		$photos = $photosRepo->findLiveByTrip($this->userId, $tripId);
		$stops = $stopsRepo->findLiveByTrip($this->userId, $tripId);

		// Compute full, single-day, and public full routes for the initial 2 stops.
		$tripRoute->between($this->userId, $tripId, StopPositions::of($photos, null, $stops, []));
		$tripRoute->between($this->userId, $tripId, StopPositions::of($photos, '2026-08-10', $stops, []), '2026-08-10');
		$tripRoute->between($this->userId, $tripId, StopPositions::of($photos, null, $stops, []), null, true);
		$this->assertCount(3, $this->rowsForTrip($tripId));

		// Add a third stop so the trip's points change.
		$this->addStopWithPhoto($tripId, 'Hofn', '2026-08-11T16:00:00', self::HOFN);

		// Before recomputing, TripStats must detect the hash mismatch and fall back to straight-line.
		$beforeRecompute = Server::get(TripStats::class)->of($this->userId)['trips'][0];
		$this->assertTrue($beforeRecompute['distanceEstimated']);
		$this->assertNotSame(120_000, $beforeRecompute['distanceM']);

		// Recomputing the full route replaces the stored row and prunes stale day/public rows.
		$updatedPhotos = $photosRepo->findLiveByTrip($this->userId, $tripId);
		$updatedStops = $stopsRepo->findLiveByTrip($this->userId, $tripId);
		$recomputed = $tripRoute->between($this->userId, $tripId, StopPositions::of($updatedPhotos, null, $updatedStops, []));
		$this->assertSame(390_000, $recomputed['distanceM']);

		$rowsAfter = $this->rowsForTrip($tripId);
		$this->assertCount(1, $rowsAfter, 'stale routes must not accumulate when points change');
		$this->assertSame(TripRouteStore::SCOPE_FULL, $rowsAfter[0]['scope']);
		$this->assertSame(390_000, $rowsAfter[0]['distance_m']);

		$afterRecompute = Server::get(TripStats::class)->of($this->userId)['trips'][0];
		$this->assertSame(390_000, $afterRecompute['distanceM']);
		$this->assertFalse($afterRecompute['distanceEstimated']);
	}

	public function testLongRoutePayloadRoundTripsWithoutTruncation(): void {
		$tripId = $this->createTrip('Grand Loop');
		$coords = [];
		for ($i = 0; $i < 4_000; $i++) {
			$coords[] = [-21.9426 + $i * 0.0001, 64.1466 + $i * 0.0001];
		}
		$route = [
			'distanceM' => 512_345,
			'segments' => [['kind' => 'road', 'coordinates' => $coords]],
			'legs' => [['kind' => 'road', 'distanceM' => 512_345, 'durationS' => 21_600]],
		];
		$encoded = json_encode($route, JSON_THROW_ON_ERROR);
		$this->assertGreaterThan(80_000, strlen($encoded), 'payload exceeds MySQL 64 KB TEXT limit');

		$hash = str_repeat('f', 64);
		$this->store->save($this->userId, $tripId, TripRouteStore::SCOPE_FULL, $hash, $route);
		$loaded = $this->store->find($this->userId, $tripId, TripRouteStore::SCOPE_FULL, $hash);

		$this->assertSame($route, $loaded);
	}

	public function testTwoUsersWithSameTripIdStayIsolated(): void {
		$sharedTripId = Uuid::v7();
		$hashA1 = str_repeat('1', 64);
		$hashA2 = str_repeat('2', 64);
		$hashB = str_repeat('3', 64);
		$routeA1 = ['distanceM' => 111_000, 'segments' => [['kind' => 'road', 'coordinates' => [[-21.9, 64.1], [-20.3, 64.3]]]], 'legs' => []];
		$routeA2 = ['distanceM' => 222_000, 'segments' => [['kind' => 'road', 'coordinates' => [[-21.9, 64.1], [-15.2, 64.2]]]], 'legs' => []];
		$routeB = ['distanceM' => 333_000, 'segments' => [['kind' => 'road', 'coordinates' => [[-20.3, 64.3], [-19.0, 63.4]]]], 'legs' => []];

		$this->store->save($this->userId, $sharedTripId, TripRouteStore::SCOPE_FULL, $hashA1, $routeA1);
		$this->store->save($this->userId, $sharedTripId, TripRouteStore::scope('2026-08-10'), $hashA1, $routeA1);
		$this->store->save($this->otherUserId, $sharedTripId, TripRouteStore::SCOPE_FULL, $hashB, $routeB);
		$this->store->save($this->otherUserId, $sharedTripId, TripRouteStore::scope('2026-08-10'), $hashB, $routeB);

		$this->assertSame($routeA1, $this->store->find($this->userId, $sharedTripId, TripRouteStore::SCOPE_FULL, $hashA1));
		$this->assertSame($routeB, $this->store->find($this->otherUserId, $sharedTripId, TripRouteStore::SCOPE_FULL, $hashB));
		$this->assertNull($this->store->find($this->userId, $sharedTripId, TripRouteStore::SCOPE_FULL, $hashB));
		$this->assertNull($this->store->find($this->otherUserId, $sharedTripId, TripRouteStore::SCOPE_FULL, $hashA1));

		// User A updating full route with a new hash prunes only User A's stale scopes, never User B's.
		$this->store->save($this->userId, $sharedTripId, TripRouteStore::SCOPE_FULL, $hashA2, $routeA2);

		$this->assertSame($routeA2, $this->store->find($this->userId, $sharedTripId, TripRouteStore::SCOPE_FULL, $hashA2));
		$this->assertCount(1, $this->rowsForTrip($sharedTripId, $this->userId));
		$this->assertSame($routeB, $this->store->find($this->otherUserId, $sharedTripId, TripRouteStore::SCOPE_FULL, $hashB));
		$this->assertSame($routeB, $this->store->find($this->otherUserId, $sharedTripId, TripRouteStore::scope('2026-08-10'), $hashB));
		$this->assertCount(2, $this->rowsForTrip($sharedTripId, $this->otherUserId));

		// Deleting User A's trip routes never touches User B's rows.
		$this->store->deleteByTrip($this->userId, $sharedTripId);

		$this->assertSame([], $this->rowsForTrip($sharedTripId, $this->userId));
		$this->assertCount(2, $this->rowsForTrip($sharedTripId, $this->otherUserId));
		$this->assertSame([$sharedTripId => ['pointsHash' => $hashB, 'distanceM' => 333_000]], $this->store->findFullDistancesForUser($this->otherUserId));
	}
}
