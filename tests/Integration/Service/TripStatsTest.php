<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Service;

use OCA\Tripbook\Db\Stop;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRouteStore;
use OCA\Tripbook\Http\OsrmClient;
use OCA\Tripbook\Service\StopPositions;
use OCA\Tripbook\Service\TripRoute;
use OCA\Tripbook\Service\TripStats;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\RowStamper;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class TripStatsTest extends TestCase {
	private string $userId;

	protected function setUp(): void {
		$this->userId = 'trip-stats-' . bin2hex(random_bytes(6));
	}

	protected function tearDown(): void {
		$db = Server::get(IDBConnection::class);
		foreach (['tripbook_trip_photos', 'tripbook_stops', 'tripbook_trip_shares', 'tripbook_trip_routes', 'tripbook_trips', 'tripbook_places', 'tripbook_users'] as $table) {
			$qb = $db->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($this->userId)))
				->executeStatement();
		}
	}

	public function testEmptyAccountReturnsZeroTripsAndCountsVisitedPlaces(): void {
		$writer = Server::get(EntityWriter::class);
		$writer->apply($this->userId, new Mutation(EntityType::Place->value, Uuid::v7(), Mutation::UPSERT, null, [
			'name' => 'Alhambra',
			'category' => 'place',
			'status' => PlaceValidator::STATUS_VISITED,
		]));
		$writer->apply($this->userId, new Mutation(EntityType::Place->value, Uuid::v7(), Mutation::UPSERT, null, [
			'name' => 'Kyoto',
			'category' => 'place',
			'status' => PlaceValidator::STATUS_PLANNED,
		]));

		$stats = Server::get(TripStats::class)->of($this->userId);
		$this->assertSame([], $stats['trips']);
		$this->assertSame(1, $stats['visitedPlacesTotal']);
	}

	public function testAggregatesDaysDistanceStopsPhotosAndConfirmedPlacesPerTrip(): void {
		$writer = Server::get(EntityWriter::class);
		$placeId = Uuid::v7();
		$writer->apply($this->userId, new Mutation(EntityType::Place->value, $placeId, Mutation::UPSERT, null, [
			'name' => 'Geysir',
			'category' => 'place',
			'status' => PlaceValidator::STATUS_VISITED,
			'latitude' => 64.3104,
			'longitude' => -20.3024,
		]));

		// Trip 1: photo trip with two stops, two visible located photos, one hidden photo, and one confirmed linked place.
		$photoTripId = Uuid::v7();
		$writer->apply($this->userId, new Mutation(EntityType::Trip->value, $photoTripId, Mutation::UPSERT, null, [
			'name' => 'Iceland 2026',
		]));
		$stop1 = Uuid::v7();
		$stop2 = Uuid::v7();
		$writer->apply($this->userId, new Mutation(EntityType::Stop->value, $stop1, Mutation::UPSERT, null, [
			'tripId' => $photoTripId,
			'name' => 'Reykjavik',
		]));
		$writer->apply($this->userId, new Mutation(EntityType::Stop->value, $stop2, Mutation::UPSERT, null, [
			'tripId' => $photoTripId,
			'name' => 'Geysir',
			'placeId' => $placeId,
			'match' => Stop::MATCH_CONFIRMED,
		]));
		$photosRepo = Server::get(TripPhotoRepository::class);
		$stamper = Server::get(RowStamper::class);
		$insertPhoto = function (string $stopId, string $extId, string $takenAt, ?float $lat, ?float $lon, bool $hidden = false) use ($photosRepo, $stamper, $photoTripId): void {
			$photo = new TripPhoto();
			$photo->id = Uuid::v7();
			$photo->userId = $this->userId;
			$photo->tripId = $photoTripId;
			$photo->stopId = $stopId;
			$photo->externalSource = TripPhoto::EXTERNAL_IMMICH;
			$photo->externalId = $extId;
			$photo->takenAt = $takenAt;
			$photo->latitude = $lat;
			$photo->longitude = $lon;
			$photo->hidden = $hidden;
			$stamper->stamp($photo, 10, ['tripId', 'externalSource', 'externalId', 'takenAt', 'latitude', 'longitude', 'stopId', 'hidden']);
			$photosRepo->insert($photo);
		};
		$insertPhoto($stop1, 'imm-1', '2026-08-10T10:00:00', 64.1466, -21.9426);
		$insertPhoto($stop2, 'imm-2', '2026-08-12T15:30:00', 64.3104, -20.3024);
		$insertPhoto($stop2, 'imm-3', '2026-08-13T09:00:00', null, null, true);

		// Trip 2: planned trip crossing a month boundary (Sep 29..Oct 2 = 2 days in Sep, 2 in Oct).
		$plannedTripId = Uuid::v7();
		$writer->apply($this->userId, new Mutation(EntityType::Trip->value, $plannedTripId, Mutation::UPSERT, null, [
			'name' => 'Japan 2027',
			'startDate' => '2027-09-29',
			'endDate' => '2027-10-02',
		]));

		$stats = Server::get(TripStats::class)->of($this->userId);
		$this->assertSame(1, $stats['visitedPlacesTotal']);
		$this->assertCount(2, $stats['trips']);

		$byId = [];
		foreach ($stats['trips'] as $item) {
			$byId[$item['id']] = $item;
		}

		$iceland = $byId[$photoTripId];
		$this->assertSame(2026, $iceland['year']);
		$this->assertSame(8, $iceland['month']);
		$this->assertSame('2026-08-10', $iceland['startDate']);
		$this->assertSame('2026-08-12', $iceland['endDate']);
		$this->assertSame(2, $iceland['days']);
		$this->assertSame(['2026-08-10', '2026-08-12'], $iceland['dates']);
		$this->assertSame(['2026-08' => 2], $iceland['daysByMonth']);
		$this->assertSame(2, $iceland['stops']);
		$this->assertSame(2, $iceland['photos']);
		$this->assertFalse($iceland['planned']);
		$this->assertSame([$placeId], $iceland['linkedPlaceIds']);
		$this->assertNotNull($iceland['distanceM']);
		$this->assertTrue($iceland['distanceEstimated']);
		$this->assertGreaterThan(70_000, $iceland['distanceM']);
		$this->assertLessThan(100_000, $iceland['distanceM']);

		$japan = $byId[$plannedTripId];
		$this->assertSame(2027, $japan['year']);
		$this->assertSame(9, $japan['month']);
		$this->assertSame(4, $japan['days']);
		$this->assertSame(['2027-09' => 2, '2027-10' => 2], $japan['daysByMonth']);
		$this->assertNull($japan['distanceM']);
		$this->assertFalse($japan['distanceEstimated']);
		$this->assertSame(0, $japan['photos']);
		$this->assertTrue($japan['planned']);
	}

	public function testRoutedDistanceSurvivesCacheFlush(): void {
		$writer = Server::get(EntityWriter::class);
		$tripId = Uuid::v7();
		$writer->apply($this->userId, new Mutation(EntityType::Trip->value, $tripId, Mutation::UPSERT, null, [
			'name' => 'Fjord Loop 2026',
		]));
		$stop1 = Uuid::v7();
		$stop2 = Uuid::v7();
		$writer->apply($this->userId, new Mutation(EntityType::Stop->value, $stop1, Mutation::UPSERT, null, [
			'tripId' => $tripId,
			'name' => 'Reykjavik',
		]));
		$writer->apply($this->userId, new Mutation(EntityType::Stop->value, $stop2, Mutation::UPSERT, null, [
			'tripId' => $tripId,
			'name' => 'Geysir',
		]));
		$photosRepo = Server::get(TripPhotoRepository::class);
		$stamper = Server::get(RowStamper::class);
		foreach ([
			[$stop1, 'ext-1', '2026-07-10T10:00:00', 64.1466, -21.9426],
			[$stop2, 'ext-2', '2026-07-10T14:00:00', 64.3104, -20.3024],
		] as [$stopId, $extId, $takenAt, $lat, $lon]) {
			$photo = new TripPhoto();
			$photo->id = Uuid::v7();
			$photo->userId = $this->userId;
			$photo->tripId = $tripId;
			$photo->stopId = $stopId;
			$photo->externalSource = TripPhoto::EXTERNAL_IMMICH;
			$photo->externalId = $extId;
			$photo->takenAt = $takenAt;
			$photo->latitude = $lat;
			$photo->longitude = $lon;
			$stamper->stamp($photo, 10, ['tripId', 'externalSource', 'externalId', 'takenAt', 'latitude', 'longitude', 'stopId']);
			$photosRepo->insert($photo);
		}

		$osrm = $this->createMock(OsrmClient::class);
		$osrm->expects($this->once())->method('line')->willReturn([
			'distanceM' => 135_000,
			'coordinates' => [[-21.9426, 64.1466], [-20.3024, 64.3104]],
			'legs' => [['distanceM' => 135_000, 'durationS' => 6_000]],
		]);
		$tripRoute = new TripRoute($osrm, Server::get(TripRouteStore::class));
		$allPhotos = $photosRepo->findLiveByTrip($this->userId, $tripId);
		$positions = StopPositions::of($allPhotos, null, [], []);
		$tripRoute->between($this->userId, $tripId, $positions);

		Server::get(ICacheFactory::class)->createDistributed('tripbook_route')->clear();

		$stats = Server::get(TripStats::class)->of($this->userId);
		$this->assertCount(1, $stats['trips']);
		$this->assertSame(135_000, $stats['trips'][0]['distanceM']);
		$this->assertFalse($stats['trips'][0]['distanceEstimated']);
	}
}
