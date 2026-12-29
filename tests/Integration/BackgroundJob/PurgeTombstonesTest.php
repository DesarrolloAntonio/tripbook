<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\BackgroundJob;

use OCA\Tripbook\BackgroundJob\PurgeTombstones;
use OCA\Tripbook\Db\AutofillRequest;
use OCA\Tripbook\Db\AutofillRequestRepository;
use OCA\Tripbook\Db\PushResultStore;
use OCA\Tripbook\Db\TripRouteStore;
use OCA\Tripbook\Db\UserStateRepository;
use OCA\Tripbook\Service\ImmichPreviewCache;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\PullService;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Tests\Integration\CollectionRows;
use OCA\Tripbook\Tests\Integration\TripPhotoRows;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class PurgeTombstonesTest extends TestCase {
	private const array TABLES = ['tripbook_memberships', 'tripbook_collections', 'tripbook_categories', 'tripbook_trips', 'tripbook_trip_routes', 'tripbook_trip_checklists', 'tripbook_checklist_templates', 'tripbook_trip_bookings', 'tripbook_trip_expenses', 'tripbook_trip_photos', 'tripbook_stops', 'tripbook_photos', 'tripbook_places', 'tripbook_travel', 'tripbook_users', 'tripbook_clients', 'tripbook_push_results', 'tripbook_autofill'];
	/**
	 * The job purges for every user of the instance. Its clock is therefore set long before the app
	 * existed: only the rows that a test ages are old enough for it, never the data of real users.
	 */
	private const int NOW = 1_500_000_000;
	private const int DAY = 86400;

	private IDBConnection $connection;
	private EntityWriter $writer;
	private string $userId;
	private string $otherUserId;
	private string $clientPrefix;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->writer = Server::get(EntityWriter::class);
		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'purge-' . $suffix;
		$this->otherUserId = 'purge-other-' . $suffix;
		$this->clientPrefix = $suffix;
	}

	protected function tearDown(): void {
		while ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		foreach (self::TABLES as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->in('user_id', $qb->createNamedParameter([$this->userId, $this->otherUserId], IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
	}

	/** @param array<string, mixed> $fields */
	private function upsert(string $userId, string $type, array $fields): string {
		$id = Uuid::v7();
		$result = $this->writer->apply($userId, new Mutation($type, $id, 'upsert', null, $fields));
		$this->assertSame(ApplyResult::APPLIED, $result->status);
		return $id;
	}

	private function delete(string $userId, string $type, string $id): int {
		$result = $this->writer->apply($userId, new Mutation($type, $id, 'delete', null, []));
		$this->assertSame(ApplyResult::APPLIED, $result->status);
		return (int)$result->version;
	}

	private function age(string $table, string $id, int $days): void {
		$qb = $this->connection->getQueryBuilder();
		$qb->update($table)
			->set('updated_at', $qb->createNamedParameter(new \DateTimeImmutable('@' . (self::NOW - $days * self::DAY)), IQueryBuilder::PARAM_DATETIME_IMMUTABLE))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id)))
			->executeStatement();
	}

	private function exists(string $table, string $id): bool {
		$qb = $this->connection->getQueryBuilder();
		$result = $qb->select('id')->from($table)->where($qb->expr()->eq('id', $qb->createNamedParameter($id)))->executeQuery();
		$found = $result->fetchOne() !== false;
		$result->closeCursor();
		return $found;
	}

	private function purgedVersion(string $userId): int {
		return Server::get(UserStateRepository::class)->find($userId)?->purgedVersion ?? -1;
	}

	private function runJob(): void {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		$job = new PurgeTombstones(
			$time,
			$this->connection,
			Server::get(IAppConfig::class),
			Server::get(PushResultStore::class),
			Server::get(AutofillRequestRepository::class),
			Server::get(ImmichPreviewCache::class),
			Server::get(TripRouteStore::class),
		);
		$job->start(Server::get(IJobList::class));
	}

	private function client(string $suffix, string $userId, int $daysAgo): string {
		$id = substr($this->clientPrefix . '-' . $suffix, 0, 36);
		$qb = $this->connection->getQueryBuilder();
		$qb->insert('tripbook_clients')
			->values([
				'client_id' => $qb->createNamedParameter($id),
				'user_id' => $qb->createNamedParameter($userId),
				'last_mutation_id' => $qb->createNamedParameter(5, IQueryBuilder::PARAM_INT),
				'last_seen' => $qb->createNamedParameter(new \DateTimeImmutable('@' . (self::NOW - $daysAgo * self::DAY)), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
			])
			->executeStatement();
		return $id;
	}

	public function testPurgesOldTombstonesOnly(): void {
		$oldPlace = $this->upsert($this->userId, 'place', ['name' => 'Old']);
		$recentPlace = $this->upsert($this->userId, 'place', ['name' => 'Recent']);
		$livePlace = $this->upsert($this->userId, 'place', ['name' => 'Live']);
		$oldCollection = $this->upsert($this->userId, 'collection', ['name' => 'OldC']);
		$otherUserPlace = $this->upsert($this->otherUserId, 'place', ['name' => 'Other']);
		$this->delete($this->userId, 'place', $oldPlace);
		$this->delete($this->userId, 'place', $recentPlace);
		$this->delete($this->userId, 'collection', $oldCollection);
		$this->delete($this->otherUserId, 'place', $otherUserPlace);
		$this->age('tripbook_places', $oldPlace, 91);
		$this->age('tripbook_places', $recentPlace, 89);
		$this->age('tripbook_collections', $oldCollection, 200);
		$this->age('tripbook_places', $livePlace, 500);
		$this->age('tripbook_places', $otherUserPlace, 91);

		$this->runJob();

		$this->assertFalse($this->exists('tripbook_places', $oldPlace));
		$this->assertFalse($this->exists('tripbook_collections', $oldCollection));
		$this->assertTrue($this->exists('tripbook_places', $recentPlace));
		$this->assertTrue($this->exists('tripbook_places', $livePlace), 'live rows are never purged, however old');
		$this->assertFalse($this->exists('tripbook_places', $otherUserPlace));
	}

	public function testPurgesMoreTombstonesThanOneBatchHolds(): void {
		$old = new \DateTimeImmutable('@' . (self::NOW - 200 * self::DAY));
		$tombstones = CollectionRows::insert($this->userId, 2005, true, $old);
		$live = CollectionRows::insert($this->userId, 3, false, $old);

		$this->runJob();

		$this->assertSame([], array_filter($tombstones['ids'], fn (string $id): bool => $this->exists('tripbook_collections', $id)));
		$this->assertCount(3, array_filter($live['ids'], fn (string $id): bool => $this->exists('tripbook_collections', $id)));
		$this->assertSame($tombstones['version'], $this->purgedVersion($this->userId));
	}

	public function testPurgesMembershipTombstones(): void {
		$place = $this->upsert($this->userId, 'place', ['name' => 'P']);
		$collection = $this->upsert($this->userId, 'collection', ['name' => 'C']);
		$membership = $this->upsert($this->userId, 'membership', ['placeId' => $place, 'collectionId' => $collection]);
		$this->delete($this->userId, 'membership', $membership);
		$this->age('tripbook_memberships', $membership, 100);

		$this->runJob();

		$this->assertFalse($this->exists('tripbook_memberships', $membership));
		$this->assertTrue($this->exists('tripbook_places', $place));
	}

	public function testPurgesCategoryTombstones(): void {
		$old = $this->upsert($this->userId, 'category', ['name' => 'Old']);
		$live = $this->upsert($this->userId, 'category', ['name' => 'Live']);
		$this->delete($this->userId, 'category', $old);
		$this->age('tripbook_categories', $old, 100);
		$this->age('tripbook_categories', $live, 100);

		$this->runJob();

		$this->assertFalse($this->exists('tripbook_categories', $old));
		$this->assertTrue($this->exists('tripbook_categories', $live));
	}

	public function testPurgesTripStopAndTripPhotoTombstones(): void {
		$trip = $this->upsert($this->userId, 'trip', ['name' => 'Old']);
		$keptTrip = $this->upsert($this->userId, 'trip', ['name' => 'Live']);
		$stop = $this->upsert($this->userId, 'stop', ['tripId' => $trip]);
		$photo = TripPhotoRows::insert($this->userId, $trip);
		$routes = Server::get(TripRouteStore::class);
		$sampleRoute = ['distanceM' => 12_000, 'segments' => [], 'legs' => []];
		$this->delete($this->userId, 'trip', $trip);
		// Simulate a leftover route row on an existing trip tombstone, plus a live trip's route.
		$routes->save($this->userId, $trip, TripRouteStore::SCOPE_FULL, str_repeat('a', 64), $sampleRoute);
		$routes->save($this->userId, $keptTrip, TripRouteStore::SCOPE_FULL, str_repeat('b', 64), $sampleRoute);
		$this->age('tripbook_trips', $trip, 100);
		$this->age('tripbook_trip_photos', $photo, 100);
		$this->age('tripbook_stops', $stop, 100);

		$this->runJob();

		$this->assertFalse($this->exists('tripbook_trips', $trip));
		$this->assertFalse($this->exists('tripbook_stops', $stop));
		$this->assertFalse($this->exists('tripbook_trip_photos', $photo));
		$this->assertNull($routes->find($this->userId, $trip, TripRouteStore::SCOPE_FULL, str_repeat('a', 64)));
		$this->assertNotNull($routes->find($this->userId, $keptTrip, TripRouteStore::SCOPE_FULL, str_repeat('b', 64)));
	}

	public function testSetsPurgedVersionSoOldCursorsReset(): void {
		$kept = $this->upsert($this->userId, 'place', ['name' => 'Kept']);
		$old = $this->upsert($this->userId, 'place', ['name' => 'Old']);
		$pull = Server::get(PullService::class);
		$cursor = $pull->pull($this->userId, 0)['cursor'];
		$this->assertGreaterThan(0, $cursor);
		$deletedVersion = $this->delete($this->userId, 'place', $old);
		$this->age('tripbook_places', $old, 120);

		$this->runJob();

		$this->assertSame($deletedVersion, $this->purgedVersion($this->userId));
		$reset = $pull->pull($this->userId, $cursor);
		$this->assertTrue($reset['reset']);
		$this->assertSame(0, $reset['cursor']);
		$full = $pull->pull($this->userId, 0);
		$this->assertFalse($full['reset']);
		$this->assertContains($kept, array_map(static fn (array $p): string => (string)$p['id'], $full['changes']['places']));

		// A client that already saw the purged deletion is not reset.
		$this->assertFalse($pull->pull($this->userId, $deletedVersion)['reset']);
	}

	/**
	 * A new device downloads everything in pages. The deletions that were purged before it started are nothing it can
	 * have missed: it must reach the last page, not be told to start over after every first one.
	 */
	public function testADownloadFromZeroInSeveralPagesEndsAfterAPurge(): void {
		$kept = [];
		foreach (['A', 'B', 'C'] as $name) {
			$kept[] = $this->upsert($this->userId, 'place', ['name' => $name]);
		}
		$old = $this->upsert($this->userId, 'place', ['name' => 'Old']);
		$this->delete($this->userId, 'place', $old);
		$this->age('tripbook_places', $old, 120);
		$this->runJob();
		$pull = Server::get(PullService::class);

		$received = [];
		$cursor = 0;
		$purgedVersion = null;
		for ($requests = 0; $requests < 10; $requests++) {
			$page = $pull->pull($this->userId, $cursor, 1, $purgedVersion);
			$this->assertFalse($page['reset'], "told to start over after request $requests");
			array_push($received, ...array_column($page['changes']['places'], 'id'));
			$cursor = $page['cursor'];
			$purgedVersion = $page['purgedVersion'];
			if (!$page['hasMore']) {
				break;
			}
		}

		$this->assertSame($kept, $received);
	}

	public function testPurgedVersionNeverDecreasesAndOnlyChangesForPurgedUsers(): void {
		$old = $this->upsert($this->userId, 'place', ['name' => 'Old']);
		$this->upsert($this->otherUserId, 'place', ['name' => 'Live']);
		$this->delete($this->userId, 'place', $old);
		$this->age('tripbook_places', $old, 100);
		$qb = $this->connection->getQueryBuilder();
		$qb->update('tripbook_users')
			->set('purged_version', $qb->createNamedParameter(1000, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($this->userId)))
			->executeStatement();

		$this->runJob();

		$this->assertFalse($this->exists('tripbook_places', $old));
		$this->assertSame(1000, $this->purgedVersion($this->userId));
		$this->assertSame(0, $this->purgedVersion($this->otherUserId));
	}

	public function testPurgedTombstoneIsNotResurrectedByAStaleEdit(): void {
		$place = $this->upsert($this->userId, 'place', ['name' => 'Gone']);
		$seen = Server::get(PullService::class)->pull($this->userId, 0)['cursor'];
		$this->delete($this->userId, 'place', $place);
		$this->age('tripbook_places', $place, 120);
		$this->runJob();
		$this->assertFalse($this->exists('tripbook_places', $place));

		// A device that was offline since before the delete edits the place.
		$result = $this->writer->apply($this->userId, new Mutation('place', $place, 'upsert', $seen, ['name' => 'Back']));

		$this->assertSame(ApplyResult::REJECTED, $result->status);
		$this->assertSame(ApplyResult::REASON_DELETED, $result->reason);
		$this->assertNull($result->server);
		$this->assertFalse($this->exists('tripbook_places', $place));
	}

	public function testRemovesStaleClients(): void {
		$stale = $this->client('stale', $this->userId, 181);
		$fresh = $this->client('fresh', $this->userId, 179);

		$this->runJob();

		$qb = $this->connection->getQueryBuilder();
		$result = $qb->select('client_id')->from('tripbook_clients')
			->where($qb->expr()->in('client_id', $qb->createNamedParameter([$stale, $fresh], IQueryBuilder::PARAM_STR_ARRAY)))
			->executeQuery();
		$left = $result->fetchFirstColumn();
		$result->closeCursor();
		$this->assertSame([$fresh], $left);
	}

	/** @return list<int> mutation ids with a stored result for the client */
	private function storedResults(string $clientId): array {
		$qb = $this->connection->getQueryBuilder();
		$result = $qb->select('mutation_id')->from(PushResultStore::TABLE)
			->where($qb->expr()->eq('client_id', $qb->createNamedParameter($clientId)))
			->orderBy('mutation_id')
			->executeQuery();
		$ids = array_map(intval(...), $result->fetchFirstColumn());
		$result->closeCursor();
		return $ids;
	}

	public function testPurgesPushResultsOlderThanThirtyDaysAndThoseOfStaleClients(): void {
		$store = Server::get(PushResultStore::class);
		$result = ['status' => 'applied', 'version' => 1, 'reason' => null, 'conflictFields' => [], 'server' => null];
		$fresh = $this->client('fresh', $this->userId, 1);
		$store->save($fresh, 1, $this->userId, $result, new \DateTimeImmutable('@' . (self::NOW - 31 * self::DAY)));
		$store->save($fresh, 2, $this->userId, $result, new \DateTimeImmutable('@' . (self::NOW - 29 * self::DAY)));
		$stale = $this->client('stale', $this->userId, 181);
		// Not old by itself (clock skew, manual edits): removed with its client.
		$store->save($stale, 1, $this->userId, $result, new \DateTimeImmutable('@' . (self::NOW - self::DAY)));

		$this->runJob();

		$this->assertSame([2], $this->storedResults($fresh));
		$this->assertSame([], $this->storedResults($stale));
	}

	private function autofillRequest(int $secondsAgo): string {
		$request = new AutofillRequest();
		$request->id = Uuid::v7();
		$request->userId = $this->userId;
		$request->query = 'tower';
		$request->lang = 'en';
		$request->createdAt = new \DateTimeImmutable('@' . (self::NOW - $secondsAgo));
		Server::get(AutofillRequestRepository::class)->insert($request);
		return $request->id;
	}

	public function testPurgesAutofillDraftsOlderThanTheirLifetime(): void {
		$old = $this->autofillRequest(AutofillRequest::LIFETIME_SECONDS + 1);
		$fresh = $this->autofillRequest(AutofillRequest::LIFETIME_SECONDS - 60);

		$this->runJob();

		$repository = Server::get(AutofillRequestRepository::class);
		$this->assertNull($repository->findOwned($this->userId, $old));
		$this->assertNotNull($repository->findOwned($this->userId, $fresh));
	}
}
