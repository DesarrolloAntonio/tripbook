<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Service;

use OCA\Tripbook\BackgroundJob\RecalculateTravel;
use OCA\Tripbook\BackgroundJob\RetryUnfinishedTravel;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\TravelRepository;
use OCA\Tripbook\Db\UserStateRepository;
use OCA\Tripbook\Exception\NoRoute;
use OCA\Tripbook\Http\OsrmClient;
use OCA\Tripbook\Service\PlaceReferenceCache;
use OCA\Tripbook\Service\SettingsService;
use OCA\Tripbook\Service\Sleeper;
use OCA\Tripbook\Service\TravelQueue;
use OCA\Tripbook\Service\TravelService;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\PullService;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\VersionClock;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/** Never touches the network: OsrmClient is a mock. */
final class TravelServiceTest extends TestCase {
	private const array TABLES = ['tripbook_memberships', 'tripbook_collections', 'tripbook_photos', 'tripbook_places', 'tripbook_travel', 'tripbook_users'];
	private const array HOME = ['lat' => 40.0, 'lon' => -3.0, 'label' => null];

	private IDBConnection $connection;
	private EntityWriter $writer;
	private SettingsService $settings;
	private TravelRepository $travel;
	private IJobList $jobs;
	private OsrmClient&MockObject $osrm;
	private Sleeper&MockObject $sleeper;
	private TravelService $service;
	private string $userId;
	private string $otherUserId;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$this->settings = Server::get(SettingsService::class);
		$this->travel = Server::get(TravelRepository::class);
		$this->jobs = Server::get(IJobList::class);
		$this->osrm = $this->createMock(OsrmClient::class);
		$this->sleeper = $this->createMock(Sleeper::class);
		$this->service = new TravelService(
			$this->connection,
			Server::get(VersionClock::class),
			$this->travel,
			Server::get(PlaceRepository::class),
			Server::get(UserStateRepository::class),
			$this->osrm,
			$this->sleeper,
			Server::get(TravelQueue::class),
			Server::get(PlaceReferenceCache::class),
		);
		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'trav-' . $suffix;
		$this->otherUserId = 'trav-other-' . $suffix;
	}

	protected function tearDown(): void {
		while ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		Server::get(AfterCommit::class)->discardSince(0);
		foreach ([$this->userId, $this->otherUserId] as $uid) {
			foreach ($this->jobs->getJobsIterator(RecalculateTravel::class, null, 0) as $job) {
				/** @var array<string, mixed> $argument */
				$argument = $job->getArgument();
				if (($argument['userId'] ?? null) === $uid) {
					$this->jobs->remove($job, $argument);
				}
			}
		}
		foreach (self::TABLES as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->in('user_id', $qb->createNamedParameter([$this->userId, $this->otherUserId], IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
	}

	/** @param array<string, mixed> $extra */
	private function place(array $extra = [], ?string $userId = null): string {
		$id = Uuid::v7();
		$result = $this->writer->apply($userId ?? $this->userId, new Mutation('place', $id, 'upsert', null, ['name' => 'P', ...$extra]));
		$this->assertSame('applied', $result->status);
		return $id;
	}

	private function located(): string {
		return $this->place(['latitude' => 41.0, 'longitude' => -4.0]);
	}

	private function moveTo(string $placeId, float $latitude): void {
		$seen = Server::get(VersionClock::class)->current($this->userId);
		$result = $this->writer->apply($this->userId, new Mutation('place', $placeId, 'upsert', $seen, ['latitude' => $latitude, 'longitude' => -4.0]));
		$this->assertSame('applied', $result->status);
	}

	private function setHome(): void {
		$this->settings->update($this->userId, ['home' => self::HOME]);
	}

	/** @return array{status: string, durationS: ?int, distanceM: ?int, version: int}|null */
	private function row(string $placeId): ?array {
		$travel = $this->travel->findByPlaceIds($this->userId, [$placeId])[$placeId] ?? null;
		return $travel === null ? null : ['status' => $travel->status, 'durationS' => $travel->durationS, 'distanceM' => $travel->distanceM, 'version' => $travel->version];
	}

	private function hasJob(array $argument): bool {
		return $this->jobs->has(RecalculateTravel::class, $argument);
	}

	public function testRefreshStoresRouteFromHomeAndStampsVersion(): void {
		$this->setHome();
		$placeId = $this->located();
		$seenWhileRouting = null;
		$this->osrm->expects($this->once())->method('route')->with(40.0, -3.0, 41.0, -4.0)
			->willReturnCallback(function () use ($placeId, &$seenWhileRouting): array {
				$seenWhileRouting = [$this->row($placeId), $this->connection->inTransaction()];
				return ['durationS' => 3600, 'distanceM' => 90000];
			});
		$before = Server::get(VersionClock::class)->current($this->userId);

		$this->service->refresh($this->userId, $placeId);

		$row = $this->row($placeId);
		$this->assertNotNull($row);
		$this->assertSame(['ok', 3600, 90000], [$row['status'], $row['durationS'], $row['distanceM']]);
		$this->assertGreaterThan($before, $row['version']);
		$this->assertSame($row['version'], Server::get(VersionClock::class)->current($this->userId));
		// The pending state was visible before the network call, which ran outside any transaction.
		$this->assertNotNull($seenWhileRouting);
		$this->assertSame('pending', $seenWhileRouting[0]['status'] ?? null);
		$this->assertFalse($seenWhileRouting[1]);
		// It comes out in pull.
		$page = Server::get(PullService::class)->pull($this->userId, $before);
		$this->assertSame([$placeId], array_column($page['changes']['travel'], 'placeId'));
	}

	public function testNoHomeMarksTravelNoneAndKeepsRow(): void {
		$this->setHome();
		$placeId = $this->located();
		$this->osrm->method('route')->willReturn(['durationS' => 60, 'distanceM' => 1000]);
		$this->service->refresh($this->userId, $placeId);
		$okVersion = $this->row($placeId)['version'] ?? 0;

		$this->settings->update($this->userId, ['home' => null]);
		$this->service->refresh($this->userId, $placeId);

		$row = $this->row($placeId);
		$this->assertNotNull($row, 'the row is never deleted');
		$this->assertSame(['none', null, null], [$row['status'], $row['durationS'], $row['distanceM']]);
		$this->assertGreaterThan($okVersion, $row['version']);

		// Refreshing again changes nothing, so it takes no version.
		$this->service->refresh($this->userId, $placeId);
		$this->assertSame($row['version'], $this->row($placeId)['version'] ?? 0);
	}

	public function testPlaceWithoutCoordinatesAndDeletedPlaceAreNone(): void {
		$this->setHome();
		$this->osrm->expects($this->never())->method('route');
		$bare = $this->place();
		$this->service->refresh($this->userId, $bare);
		$this->assertSame('none', $this->row($bare)['status'] ?? null);

		$gone = $this->located();
		$this->writer->apply($this->userId, new Mutation('place', $gone, 'delete', null, []));
		$this->service->refresh($this->userId, $gone);
		$this->assertSame('none', $this->row($gone)['status'] ?? null);

		// An id that never existed (or belongs to someone else) gets no row.
		$foreign = $this->place(['latitude' => 1.0, 'longitude' => 1.0], $this->otherUserId);
		$this->service->refresh($this->userId, $foreign);
		$this->assertNull($this->row($foreign));
		$this->service->refresh($this->userId, Uuid::v7());
	}

	public function testFailureMarksFailed(): void {
		$this->setHome();
		$placeId = $this->located();
		$this->osrm->method('route')->willReturn(null);

		$this->service->refresh($this->userId, $placeId);

		$row = $this->row($placeId);
		$this->assertNotNull($row);
		$this->assertSame(['failed', null, null], [$row['status'], $row['durationS'], $row['distanceM']]);
	}

	public function testAPlaceNoRoadLeadsToIsMarkedSoAndNotAsAFailure(): void {
		$this->setHome();
		$placeId = $this->located();
		$this->osrm->method('route')->willThrowException(new NoRoute());

		$this->service->refresh($this->userId, $placeId);

		$this->assertSame('no_route', $this->row($placeId)['status'] ?? null);
		$this->assertSame([], $this->travel->findUnfinishedPlaceIds($this->userId));
	}

	public function testPlacesWithoutRouteDoNotStopTheRun(): void {
		$this->setHome();
		$ids = [$this->located(), $this->located(), $this->located(), $this->located()];
		sort($ids);
		$answers = [new NoRoute(), new NoRoute(), new NoRoute(), ['durationS' => 60, 'distanceM' => 900]];
		$this->osrm->expects($this->exactly(4))->method('route')->willReturnCallback(static function () use (&$answers): array {
			$answer = array_shift($answers);
			return $answer instanceof NoRoute ? throw $answer : $answer;
		});

		$this->service->refreshAll($this->userId);

		$this->assertSame('ok', $this->row($ids[3])['status'] ?? null);
	}

	public function testRefreshAllPausesBetweenRequestsOnly(): void {
		$this->setHome();
		$a = $this->located();
		$b = $this->located();
		$bare = $this->place();
		$c = $this->located();
		$this->osrm->expects($this->exactly(3))->method('route')->willReturn(['durationS' => 1, 'distanceM' => 2]);
		$this->sleeper->expects($this->exactly(2))->method('pause')->with(1);

		$this->service->refreshAll($this->userId);

		foreach ([$a, $b, $c] as $id) {
			$this->assertSame('ok', $this->row($id)['status'] ?? null);
		}
		$this->assertSame('none', $this->row($bare)['status'] ?? null);
	}

	public function testRefreshAllWithoutHomeMarksEverythingNoneWithoutNetwork(): void {
		$a = $this->located();
		$this->osrm->expects($this->never())->method('route');
		$this->sleeper->expects($this->never())->method('pause');
		$this->service->refreshAll($this->userId);
		$this->assertSame('none', $this->row($a)['status'] ?? null);
	}

	public function testHomeChangeRequeuesAllPlaces(): void {
		$this->located();
		$this->assertFalse($this->hasJob(['userId' => $this->userId]));

		$this->settings->update($this->userId, ['home' => self::HOME]);
		$this->assertTrue($this->hasJob(['userId' => $this->userId]), 'set');
		$this->jobs->remove(RecalculateTravel::class, ['userId' => $this->userId]);

		$this->settings->update($this->userId, ['home' => self::HOME, 'photoFolder' => 'Other']);
		$this->assertFalse($this->hasJob(['userId' => $this->userId]), 'same home: nothing to recompute');

		$this->settings->update($this->userId, ['home' => ['lat' => 41.0, 'lon' => -3.0]]);
		$this->assertTrue($this->hasJob(['userId' => $this->userId]), 'changed');
		$this->jobs->remove(RecalculateTravel::class, ['userId' => $this->userId]);

		$this->settings->update($this->userId, ['home' => null]);
		$this->assertTrue($this->hasJob(['userId' => $this->userId]), 'cleared');
		$this->jobs->remove(RecalculateTravel::class, ['userId' => $this->userId]);

		$this->settings->update($this->userId, ['photoFolder' => 'Photos']);
		$this->assertFalse($this->hasJob(['userId' => $this->userId]), 'folder only');
	}

	public function testAnotherHomeForgetsTheDrivesMeasuredFromTheOldOne(): void {
		$this->setHome();
		$placeId = $this->located();
		$this->osrm->method('route')->willReturn(['durationS' => 100, 'distanceM' => 200]);
		$this->service->refresh($this->userId, $placeId);
		$other = $this->place(['latitude' => 41.0, 'longitude' => -4.0], $this->otherUserId);

		$settings = $this->settings->update($this->userId, ['home' => ['lat' => 41.0, 'lon' => -3.0]]);

		$this->assertSame(
			['status' => 'pending', 'durationS' => null, 'distanceM' => null, 'version' => $settings['version']],
			$this->row($placeId),
			'not shown as the drive from the new home, and found by the daily retry if the calculation gets lost',
		);
		$this->assertSame([$this->userId], $this->travel->findUserIdsWithUnfinished());
		$this->assertSame([], $this->travel->findByPlaceIds($this->otherUserId, [$other]));
	}

	public function testAPlaceLocatedDuringTheRunIsNotMarkedAsHavingNoDrive(): void {
		$this->setHome();
		$ids = [$this->place(), $this->place()];
		sort($ids);
		[$first, $second] = $ids;
		$this->moveTo($first, 41.0);
		$this->osrm->method('route')->willReturnCallback(function () use ($second): array {
			// The run read its places before this: its copy of the second one has no position.
			$this->moveTo($second, 42.0);
			return ['durationS' => 100, 'distanceM' => 200];
		});

		$this->service->refreshAll($this->userId);

		$this->assertSame('ok', $this->row($first)['status'] ?? null);
		$this->assertNotSame('none', $this->row($second)['status'] ?? null, 'its own calculation, queued by the move, says what its drive is');
		$this->assertTrue($this->hasJob(['userId' => $this->userId, 'placeId' => $second]));
	}

	public function testRejectedSettingsEnqueueNothing(): void {
		try {
			$this->settings->update($this->userId, ['home' => ['lat' => 'x', 'lon' => 1]]);
			$this->fail('expected ValidationFailed');
		} catch (\OCA\Tripbook\Exception\ValidationFailed) {
		}
		$this->assertFalse($this->hasJob(['userId' => $this->userId]));
	}

	public function testWriterEnqueuesJobOnlyWhenCoordinatesChangeOrPlaceIsDeleted(): void {
		$bare = $this->place();
		$this->assertFalse($this->hasJob(['userId' => $this->userId, 'placeId' => $bare]), 'created without coordinates');

		$located = $this->located();
		$this->assertTrue($this->hasJob(['userId' => $this->userId, 'placeId' => $located]), 'created with coordinates');
		$this->jobs->remove(RecalculateTravel::class, ['userId' => $this->userId, 'placeId' => $located]);

		$seen = Server::get(VersionClock::class)->current($this->userId);
		$rename = $this->writer->apply($this->userId, new Mutation('place', $located, 'upsert', $seen, ['name' => 'Renamed']));
		$this->assertSame('applied', $rename->status);
		$this->assertFalse($this->hasJob(['userId' => $this->userId, 'placeId' => $located]), 'rename');

		$seen = Server::get(VersionClock::class)->current($this->userId);
		$move = $this->writer->apply($this->userId, new Mutation('place', $located, 'upsert', $seen, ['latitude' => 42.0, 'longitude' => -4.5]));
		$this->assertSame('applied', $move->status);
		$this->assertTrue($this->hasJob(['userId' => $this->userId, 'placeId' => $located]), 'moved');
		$this->jobs->remove(RecalculateTravel::class, ['userId' => $this->userId, 'placeId' => $located]);

		$this->writer->apply($this->userId, new Mutation('place', $located, 'delete', null, []));
		$this->assertTrue($this->hasJob(['userId' => $this->userId, 'placeId' => $located]), 'deleted');
	}

	public function testRolledBackWriteEnqueuesNothing(): void {
		$id = Uuid::v7();
		$result = $this->writer->apply($this->userId, new Mutation('place', $id, 'upsert', null, ['name' => 'X', 'latitude' => 91.0, 'longitude' => 0.0]));
		$this->assertNotSame('applied', $result->status);
		$this->assertFalse($this->hasJob(['userId' => $this->userId, 'placeId' => $id]));
	}

	public function testRecalculateJobRunsRefreshForOnePlaceOrAll(): void {
		$this->setHome();
		$a = $this->located();
		$b = $this->located();
		$this->osrm->method('route')->willReturn(['durationS' => 5, 'distanceM' => 6]);
		$job = new RecalculateTravel(Server::get(ITimeFactory::class), $this->service);

		$job->setArgument(['userId' => $this->userId, 'placeId' => $a]);
		$job->start($this->jobs);
		$this->assertSame('ok', $this->row($a)['status'] ?? null);
		$this->assertNull($this->row($b));

		$job->setArgument(['userId' => $this->userId]);
		$job->start($this->jobs);
		$this->assertSame('ok', $this->row($b)['status'] ?? null);
	}

	public function testRetryJobRequeuesUsersWithFailedRows(): void {
		$this->setHome();
		$placeId = $this->located();
		$this->osrm->method('route')->willReturn(null);
		$this->service->refresh($this->userId, $placeId);
		$this->jobs->remove(RecalculateTravel::class, ['userId' => $this->userId, 'placeId' => $placeId]);

		$retry = new RetryUnfinishedTravel(Server::get(ITimeFactory::class), $this->travel, Server::get(TravelQueue::class), Server::get(PlaceReferenceCache::class));
		$retry->start($this->jobs);
		$this->assertTrue($this->hasJob(['userId' => $this->userId, 'unfinishedOnly' => true]));

		// Running it retries only the failed rows and succeeds now.
		$osrm = $this->createMock(OsrmClient::class);
		$osrm->method('route')->willReturn(['durationS' => 7, 'distanceM' => 8]);
		$service = new TravelService($this->connection, Server::get(VersionClock::class), $this->travel, Server::get(PlaceRepository::class), Server::get(UserStateRepository::class), $osrm, $this->sleeper, Server::get(TravelQueue::class), Server::get(PlaceReferenceCache::class));
		$job = new RecalculateTravel(Server::get(ITimeFactory::class), $service);
		$job->setArgument(['userId' => $this->userId, 'unfinishedOnly' => true]);
		$job->start($this->jobs);
		$this->assertSame('ok', $this->row($placeId)['status'] ?? null);
	}

	public function testIdenticalRecomputeKeepsVersionAndChangedOneBumpsOnce(): void {
		$this->setHome();
		$placeId = $this->located();
		$results = [['durationS' => 100, 'distanceM' => 200], ['durationS' => 100, 'distanceM' => 200], ['durationS' => 150, 'distanceM' => 250]];
		$seen = [];
		$this->osrm->method('route')->willReturnCallback(function () use (&$results, &$seen, $placeId): array {
			$seen[] = $this->row($placeId)['status'] ?? null;
			return array_shift($results);
		});
		$clock = Server::get(VersionClock::class);

		$this->service->refresh($this->userId, $placeId);
		$first = $this->row($placeId)['version'] ?? 0;
		$this->assertSame('ok', $this->row($placeId)['status'] ?? null);

		$this->service->refresh($this->userId, $placeId);
		$this->assertSame($first, $this->row($placeId)['version'] ?? 0, 'same result: no version');
		$this->assertSame($first, $clock->current($this->userId), 'and no version taken at all');

		$this->service->refresh($this->userId, $placeId);
		$row = $this->row($placeId);
		$this->assertSame([150, 250, $first + 1], [$row['durationS'] ?? 0, $row['distanceM'] ?? 0, $row['version'] ?? 0], 'changed result: exactly one new version');
		// The stored row keeps its state while recomputing: no pending in between.
		$this->assertSame(['pending', 'ok', 'ok'], $seen);
	}

	public function testRunStopsCallingOutAfterThreeConsecutiveFailures(): void {
		$this->setHome();
		$ids = [$this->located(), $this->located(), $this->located(), $this->located(), $this->located()];
		$this->osrm->expects($this->exactly(3))->method('route')->willReturn(null);

		$this->service->refreshAll($this->userId);

		foreach ($ids as $id) {
			$this->assertSame('failed', $this->row($id)['status'] ?? null);
		}
	}

	public function testSuccessResetsTheFailureCount(): void {
		$this->setHome();
		for ($i = 0; $i < 5; $i++) {
			$this->located();
		}
		$answers = [null, null, ['durationS' => 1, 'distanceM' => 1], null, null];
		$this->osrm->expects($this->exactly(5))->method('route')->willReturnCallback(static function () use (&$answers): ?array {
			return array_shift($answers);
		});
		$this->service->refreshAll($this->userId);
	}

	public function testRunIsBoundedByTimeAndQueuesContinuation(): void {
		$this->setHome();
		$ids = [$this->located(), $this->located(), $this->located()];
		$now = 1_000;
		$this->sleeper->method('now')->willReturnCallback(static function () use (&$now): int {
			return $now;
		});
		$this->osrm->expects($this->exactly(2))->method('route')->willReturnCallback(static function () use (&$now): array {
			$now += 200;
			return ['durationS' => 1, 'distanceM' => 2];
		});

		$this->service->refreshAll($this->userId);

		$statuses = array_map(fn (string $id): ?string => $this->row($id)['status'] ?? null, $ids);
		sort($statuses);
		$this->assertSame(['ok', 'ok', 'pending'], $statuses);
		$sorted = $ids;
		sort($sorted);
		$this->assertSame('pending', $this->row($sorted[2])['status'] ?? null);
		$this->assertTrue($this->hasJob(['userId' => $this->userId, 'afterPlaceId' => $sorted[1]]), 'continuation after the last processed place');
	}

	/** @return list<string> ids of $count places with an ok row from the first home, sorted by id */
	private function okPlaces(int $count): array {
		$this->setHome();
		$ids = [];
		for ($i = 0; $i < $count; $i++) {
			$ids[] = $this->located();
		}
		sort($ids);
		$this->osrm->method('route')->willReturn(['durationS' => 100, 'distanceM' => 200]);
		foreach ($ids as $id) {
			$this->service->refresh($this->userId, $id);
		}
		$this->jobs->remove(RecalculateTravel::class, ['userId' => $this->userId]);
		return $ids;
	}

	private function serviceWith(OsrmClient $osrm, Sleeper $sleeper): TravelService {
		return new TravelService($this->connection, Server::get(VersionClock::class), $this->travel, Server::get(PlaceRepository::class), Server::get(UserStateRepository::class), $osrm, $sleeper, Server::get(TravelQueue::class), Server::get(PlaceReferenceCache::class));
	}

	public function testBreakerLeavesExistingRowsUntouchedAndSchedulesDelayedContinuation(): void {
		$ids = $this->okPlaces(5);
		$before = array_map(fn (string $id): ?array => $this->row($id), $ids);
		$down = $this->createMock(OsrmClient::class);
		$down->expects($this->exactly(3))->method('route')->willReturn(null);
		$now = 5_000_000;
		$sleeper = $this->createMock(Sleeper::class);
		$sleeper->method('now')->willReturn($now);

		$this->serviceWith($down, $sleeper)->refreshAll($this->userId);

		foreach ([0, 1, 2] as $i) {
			$this->assertSame('failed', $this->row($ids[$i])['status'] ?? null, 'requested and failed');
		}
		foreach ([3, 4] as $i) {
			$this->assertSame($before[$i], $this->row($ids[$i]), 'not reached: values and version kept');
		}
		$argument = ['userId' => $this->userId, 'afterPlaceId' => $ids[2]];
		$this->assertTrue($this->hasJob($argument), 'continuation scheduled');
		$qb = $this->connection->getQueryBuilder();
		$qb->select('last_checked')->from('jobs')
			->where($qb->expr()->eq('argument_hash', $qb->createNamedParameter(hash('sha256', json_encode($argument) ?: ''))));
		$result = $qb->executeQuery();
		$job = $result->fetchAssociative();
		$result->closeCursor();
		$this->assertIsArray($job);
		// scheduleAfter() stores the earliest run time as last_checked.
		$this->assertSame($now + TravelService::CONTINUE_AFTER_FAILURES_SECONDS, (int)$job['last_checked'], 'delayed by an hour');
	}

	public function testDeadlineLeavesRowsUntouchedAndContinuationCoversTheRest(): void {
		$ids = $this->okPlaces(3);
		// The home moves: every drive is forgotten, to be computed again.
		$this->settings->update($this->userId, ['home' => ['lat' => 38.0, 'lon' => -2.0]]);
		$before = $this->row($ids[2]);
		$this->assertSame('pending', $before['status'] ?? null);
		$this->jobs->remove(RecalculateTravel::class, ['userId' => $this->userId]);

		$now = 1_000;
		$sleeper = $this->createMock(Sleeper::class);
		$sleeper->method('now')->willReturnCallback(static function () use (&$now): int {
			return $now;
		});
		$osrm = $this->createMock(OsrmClient::class);
		$osrm->expects($this->exactly(2))->method('route')->with(38.0, -2.0, 41.0, -4.0)->willReturnCallback(static function () use (&$now): array {
			$now += 200;
			return ['durationS' => 300, 'distanceM' => 400];
		});

		$this->serviceWith($osrm, $sleeper)->refreshAll($this->userId);

		$this->assertSame(300, $this->row($ids[0])['durationS'] ?? 0);
		$this->assertSame(300, $this->row($ids[1])['durationS'] ?? 0);
		$this->assertSame($before, $this->row($ids[2]), 'not reached: untouched (same version)');
		$this->assertTrue($this->hasJob(['userId' => $this->userId, 'afterPlaceId' => $ids[1]]));

		// The continuation job handles the rest.
		$osrm2 = $this->createMock(OsrmClient::class);
		$osrm2->expects($this->once())->method('route')->with(38.0, -2.0, 41.0, -4.0)->willReturn(['durationS' => 300, 'distanceM' => 400]);
		$job = new RecalculateTravel(Server::get(ITimeFactory::class), $this->serviceWith($osrm2, $this->sleeper));
		$job->setArgument(['userId' => $this->userId, 'afterPlaceId' => $ids[1]]);
		$job->start($this->jobs);
		$this->assertSame(300, $this->row($ids[2])['durationS'] ?? 0);
		$this->assertGreaterThan($before[2]['version'] ?? 0, $this->row($ids[2])['version'] ?? 0);
	}

	public function testCursorDoesNotSkipPlacesBecauseALaterPlaceNeedsNoRequest(): void {
		[$a, $b] = $this->okPlaces(2);
		// Sorts after both: a place without coordinates, which needs no request even after the stop.
		$bare = 'ffffffff-ffff-7fff-bfff-' . bin2hex(random_bytes(6));
		$created = $this->writer->apply($this->userId, new Mutation('place', $bare, 'upsert', null, ['name' => 'Bare']));
		$this->assertSame('applied', $created->status);
		$this->settings->update($this->userId, ['home' => ['lat' => 38.0, 'lon' => -2.0]]);
		$this->jobs->remove(RecalculateTravel::class, ['userId' => $this->userId]);
		$beforeB = $this->row($b);

		$now = 1_000;
		$sleeper = $this->createMock(Sleeper::class);
		$sleeper->method('now')->willReturnCallback(static function () use (&$now): int {
			return $now;
		});
		$osrm = $this->createMock(OsrmClient::class);
		$osrm->expects($this->once())->method('route')->willReturnCallback(static function () use (&$now): array {
			$now += 400; // past the deadline after the first request
			return ['durationS' => 300, 'distanceM' => 400];
		});

		$this->serviceWith($osrm, $sleeper)->refreshAll($this->userId);

		$this->assertSame($beforeB, $this->row($b), 'skipped by the stop');
		$this->assertSame('none', $this->row($bare)['status'] ?? null, 'handled without a request');
		$this->assertTrue($this->hasJob(['userId' => $this->userId, 'afterPlaceId' => $a]), 'cursor stays at the last processed place');

		$osrm2 = $this->createMock(OsrmClient::class);
		$osrm2->expects($this->once())->method('route')->willReturn(['durationS' => 300, 'distanceM' => 400]);
		$job = new RecalculateTravel(Server::get(ITimeFactory::class), $this->serviceWith($osrm2, $this->sleeper));
		$job->setArgument(['userId' => $this->userId, 'afterPlaceId' => $a]);
		$job->start($this->jobs);
		$this->assertSame(300, $this->row($b)['durationS'] ?? 0, 'the skipped place is recomputed');
	}
}
