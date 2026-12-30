<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Service;

use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Db\TripRouteStore;
use OCA\Tripbook\Db\TripShareRepository;
use OCA\Tripbook\Db\UserStateRepository;
use OCA\Tripbook\Http\OsrmClient;
use OCA\Tripbook\Service\PublicTripReader;
use OCA\Tripbook\Service\TripPhotos;
use OCA\Tripbook\Service\TripRoute;
use OCA\Tripbook\Service\TripShares;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Uuid;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class PublicTripReaderTest extends TestCase {
	private const array TABLES = [
		'tripbook_trip_shares',
		'tripbook_trip_routes',
		'tripbook_trip_photos',
		'tripbook_stops',
		'tripbook_trips',
		'tripbook_places',
		'tripbook_users',
	];

	private IDBConnection $connection;
	private string $userId;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->userId = 'pubreader-' . bin2hex(random_bytes(5));
		Server::get(IUserManager::class)->createUser($this->userId, 'Pw-' . bin2hex(random_bytes(8)));
	}

	protected function tearDown(): void {
		foreach (self::TABLES as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($this->userId)))
				->executeStatement();
		}
		Server::get(IUserManager::class)->get($this->userId)?->delete();
	}

	public function testReadNeverCallsOsrmWhenRouteIsUncachedAndServesCachedRouteOnceComputed(): void {
		$writer = Server::get(EntityWriter::class);
		$tripId = Uuid::v7();
		$writer->apply($this->userId, new Mutation(EntityType::Trip->value, $tripId, Mutation::UPSERT, null, ['name' => 'Alps']));
		$writer->apply($this->userId, new Mutation(EntityType::Stop->value, Uuid::v7(), Mutation::UPSERT, null, [
			'tripId' => $tripId,
			'name' => 'Salzburg',
			'latitude' => 47.8095,
			'longitude' => 13.0550,
		]));
		$writer->apply($this->userId, new Mutation(EntityType::Stop->value, Uuid::v7(), Mutation::UPSERT, null, [
			'tripId' => $tripId,
			'name' => 'Innsbruck',
			'latitude' => 47.2692,
			'longitude' => 11.3928,
		]));

		$share = Server::get(TripShares::class)->create($this->userId, $tripId);
		$token = (string)$share['token'];

		$osrm = $this->createMock(OsrmClient::class);
		$osrm->expects($this->once())
			->method('line')
			->willReturn([
				'distanceM' => 185_000,
				'coordinates' => [[13.0550, 47.8095], [11.3928, 47.2692]],
				'legs' => [['distanceM' => 185_000, 'durationS' => 7_200]],
			]);

		$reader = new PublicTripReader(
			Server::get(TripShareRepository::class),
			Server::get(TripRepository::class),
			Server::get(StopRepository::class),
			Server::get(TripPhotoRepository::class),
			Server::get(PlaceRepository::class),
			Server::get(UserStateRepository::class),
			new TripRoute($osrm, Server::get(TripRouteStore::class)),
			Server::get(TripPhotos::class),
		);

		// 1. Initial read() must NOT call OSRM when uncached.
		$initial = $reader->read($token);
		$this->assertNotNull($initial);
		$this->assertNull($initial['route']);

		// 2. route() computes and caches the public route (the one expected OSRM call).
		$computed = $reader->route($token);
		$this->assertNotNull($computed);
		$this->assertSame(185_000, $computed['distanceM']);

		// 3. Subsequent read() serves the cached route with zero additional OSRM calls.
		$cached = $reader->read($token);
		$this->assertNotNull($cached);
		$this->assertSame(185_000, $cached['route']['distanceM'] ?? null);
	}
}
