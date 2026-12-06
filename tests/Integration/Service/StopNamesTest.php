<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Service;

use OCA\Tripbook\BackgroundJob\NameStops;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\Http\NominatimClient;
use OCA\Tripbook\Service\GeocodeService;
use OCA\Tripbook\Service\StopNameQueue;
use OCA\Tripbook\Service\StopNames;
use OCA\Tripbook\Service\TripStops;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Tests\Integration\TripPhotoRows;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Server;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class StopNamesTest extends TestCase {
	private const array GEYSIR = [64.3104, -20.3024];
	private const array GULLFOSS = [64.3271, -20.1199];
	private const array SKOGAFOSS = [63.5321, -19.5114];

	private IDBConnection $connection;
	private StopRepository $stops;
	private NominatimClient&MockObject $nominatim;
	private StopNames $names;
	private string $userId;
	private string $tripId;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->stops = Server::get(StopRepository::class);
		$this->userId = 'stopnames-' . bin2hex(random_bytes(6));
		$this->tripId = Uuid::v7();
		Server::get(EntityWriter::class)->apply($this->userId, new Mutation('trip', $this->tripId, Mutation::UPSERT, null, ['name' => 'Iceland']));
		$this->nominatim = $this->createMock(NominatimClient::class);
		$caches = $this->createMock(ICacheFactory::class);
		$caches->method('createDistributed')->willReturn($this->createStub(ICache::class));
		$this->names = new StopNames($this->stops, Server::get(TripPhotoRepository::class), new GeocodeService($this->nominatim, $caches), Server::get(EntityWriter::class));
	}

	protected function tearDown(): void {
		foreach (['tripbook_trips', 'tripbook_trip_photos', 'tripbook_stops', 'tripbook_users'] as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($this->userId, IQueryBuilder::PARAM_STR)))
				->executeStatement();
		}
	}

	/**
	 * A stop at each position, in that order of ids.
	 *
	 * @param list<array{float, float}> $positions
	 * @return list<string> the ids of the stops
	 */
	private function stopsAt(array $positions): array {
		foreach ($positions as $hour => $position) {
			TripPhotoRows::insert($this->userId, $this->tripId, random_int(1, PHP_INT_MAX), sprintf('2026-08-12T%02d:00:00', $hour), $position[0], $position[1]);
			Server::get(TripStops::class)->group($this->userId, $this->tripId);
		}
		return array_map(static fn ($stop): string => $stop->id, $this->stops->findLiveByTrip($this->userId, $this->tripId));
	}

	private function nameOf(string $stopId): ?string {
		return $this->stops->findOwned($this->userId, $stopId)?->name;
	}

	public function testUnnamedStopsAreNamedAfterWhatIsThereInTheLanguageAsked(): void {
		[$geysir, $gullfoss] = $this->stopsAt([self::GEYSIR, self::GULLFOSS]);
		$this->nominatim->expects($this->exactly(2))->method('nameAt')->willReturnMap([
			[self::GEYSIR[0], self::GEYSIR[1], 'es', 'Geysir'],
			[self::GULLFOSS[0], self::GULLFOSS[1], 'es', 'Gullfoss'],
		]);

		$run = $this->names->nameNext($this->userId, $this->tripId, null, 10, 'es');

		$this->assertSame(['Geysir', 'Gullfoss'], [$this->nameOf($geysir), $this->nameOf($gullfoss)]);
		$this->assertSame([$geysir, $gullfoss], array_map(static fn ($stop): string => $stop->id, $run->named));
		$this->assertSame($this->stops->findOwned($this->userId, $gullfoss)?->version, $run->named[1]->version);
		$this->assertNull($run->next);
	}

	public function testANamedStopIsLeftAloneAndAPlaceWithoutANameLeavesItsStopUnnamed(): void {
		[$named, $atSea] = $this->stopsAt([self::GEYSIR, self::GULLFOSS]);
		$stop = $this->stops->findOwned($this->userId, $named);
		Server::get(EntityWriter::class)->apply($this->userId, new Mutation('stop', $named, Mutation::UPSERT, $stop?->version, ['name' => 'My geyser']));
		$this->nominatim->expects($this->once())->method('nameAt')->willReturn('');

		$run = $this->names->nameNext($this->userId, $this->tripId, null, 10, null);

		$this->assertSame(['My geyser', null], [$this->nameOf($named), $this->nameOf($atSea)]);
		$this->assertSame([], $run->named);
	}

	public function testARoundStopsAtItsLimitAndTheNextOneGoesOnFromThere(): void {
		[$first, $second, $third] = $this->stopsAt([self::GEYSIR, self::GULLFOSS, self::SKOGAFOSS]);
		$this->nominatim->method('nameAt')->willReturn('Somewhere');

		$run = $this->names->nameNext($this->userId, $this->tripId, null, 2, null);

		$this->assertSame($second, $run->next);
		$this->assertSame(['Somewhere', 'Somewhere', null], [$this->nameOf($first), $this->nameOf($second), $this->nameOf($third)]);
		$this->assertNull($this->names->nameNext($this->userId, $this->tripId, $run->next, 2, null)->next);
		$this->assertSame('Somewhere', $this->nameOf($third));
	}

	public function testAFailureOfTheServiceKeepsTheNamesGivenBeforeIt(): void {
		[$first, $second] = $this->stopsAt([self::GEYSIR, self::GULLFOSS]);
		$this->nominatim->method('nameAt')->willReturnOnConsecutiveCalls('Geysir', null);

		try {
			$this->names->nameNext($this->userId, $this->tripId, null, 10, null);
			$this->fail('expected UpstreamFailed');
		} catch (UpstreamFailed) {
		}

		$this->assertSame(['Geysir', null], [$this->nameOf($first), $this->nameOf($second)]);
	}

	/** @param array<string, mixed> $argument */
	private function runJob(array $argument, StopNameQueue $queue): void {
		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn(1_000);
		$job = new NameStops($time, $this->names, $queue, Server::get(IUserManager::class), Server::get(IFactory::class));
		$job->setArgument($argument);
		$job->start(Server::get(\OCP\BackgroundJob\IJobList::class));
	}

	public function testTheJobQueuesItselfAgainLaterWhenTheServiceFailsButNotForEver(): void {
		$this->stopsAt([self::GEYSIR]);
		$this->nominatim->method('nameAt')->willReturn(null);
		$queue = $this->createMock(StopNameQueue::class);
		$queue->expects($this->once())->method('enqueue')->with($this->userId, $this->tripId, null, 1, 1_000 + NameStops::RETRY_AFTER_SECONDS);

		$this->runJob(['userId' => $this->userId, 'tripId' => $this->tripId, 'afterStopId' => null, 'failures' => 0], $queue);
		$this->runJob(['userId' => $this->userId, 'tripId' => $this->tripId, 'afterStopId' => null, 'failures' => NameStops::MAX_FAILURES - 1], $queue);
	}
}
