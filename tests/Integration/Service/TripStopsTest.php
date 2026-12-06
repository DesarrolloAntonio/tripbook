<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Service;

use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Service\TripStops;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\VersionClock;
use OCA\Tripbook\Tests\Integration\TripPhotoRows;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class TripStopsTest extends TestCase {
	private const array GEYSIR = [64.3104, -20.3024];
	private const array GULLFOSS = [64.3271, -20.1199];

	private IDBConnection $connection;
	private TripStops $tripStops;
	private StopRepository $stops;
	private TripPhotoRepository $photos;
	private string $userId;
	private string $tripId;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->tripStops = Server::get(TripStops::class);
		$this->stops = Server::get(StopRepository::class);
		$this->photos = Server::get(TripPhotoRepository::class);
		$this->userId = 'tripstops-' . bin2hex(random_bytes(6));
		$this->tripId = Uuid::v7();
		Server::get(EntityWriter::class)->apply($this->userId, new Mutation('trip', $this->tripId, Mutation::UPSERT, null, ['name' => 'Iceland']));
	}

	protected function tearDown(): void {
		foreach (['tripbook_trips', 'tripbook_trip_photos', 'tripbook_stops', 'tripbook_users'] as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($this->userId, IQueryBuilder::PARAM_STR)))
				->executeStatement();
		}
	}

	/** @param array{float, float} $position */
	private function photoAt(array $position, string $takenAt): string {
		return TripPhotoRows::insert($this->userId, $this->tripId, random_int(1, PHP_INT_MAX), $takenAt, $position[0], $position[1]);
	}

	private function stopOf(string $photoId): ?string {
		return $this->photos->findOwned($this->userId, $photoId)?->stopId;
	}

	public function testGroupingMakesTheStopsAndPutsThePhotosInThemInOneVersion(): void {
		$geysir = $this->photoAt(self::GEYSIR, '2026-08-12T10:00:00');
		$geysirAgain = $this->photoAt(self::GEYSIR, '2026-08-12T10:20:00');
		$gullfoss = $this->photoAt(self::GULLFOSS, '2026-08-12T12:00:00');

		$this->tripStops->group($this->userId, $this->tripId);

		$stops = $this->stops->findLiveByTrip($this->userId, $this->tripId);
		$this->assertCount(2, $stops);
		$this->assertNotNull($this->stopOf($geysir));
		$this->assertSame($this->stopOf($geysir), $this->stopOf($geysirAgain));
		$this->assertNotSame($this->stopOf($geysir), $this->stopOf($gullfoss));
		$version = Server::get(VersionClock::class)->current($this->userId);
		$this->assertSame([$version, $version], [$stops[0]->version, $stops[1]->version]);
		$this->assertSame($version, $this->photos->findOwned($this->userId, $gullfoss)?->version);
		$this->assertSame($version, Server::get(TripRepository::class)->findOwned($this->userId, $this->tripId)?->version);
		$this->assertNull($stops[0]->name);
	}

	public function testGroupingAgainWritesNothing(): void {
		$this->photoAt(self::GEYSIR, '2026-08-12T10:00:00');
		$this->tripStops->group($this->userId, $this->tripId);
		$version = Server::get(VersionClock::class)->current($this->userId);

		$this->tripStops->group($this->userId, $this->tripId);

		$this->assertSame($version, Server::get(VersionClock::class)->current($this->userId));
	}

	public function testATripOfAnotherUserIsNotFound(): void {
		$this->expectException(NotFound::class);

		$this->tripStops->group('someone-else', $this->tripId);
	}
}
