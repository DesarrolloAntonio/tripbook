<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Sync;

use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\PushResultStore;
use OCA\Tripbook\Db\SyncClientRepository;
use OCA\Tripbook\Exception\ClientForbidden;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Service\BookingAttachments;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\PushService;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\VersionClock;
use OCA\Tripbook\Tests\Integration\TripPhotoRows;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class PushServiceTest extends TestCase {
	private const array TABLES = ['tripbook_memberships', 'tripbook_collections', 'tripbook_categories', 'tripbook_trips', 'tripbook_trip_checklists', 'tripbook_checklist_templates', 'tripbook_trip_bookings', 'tripbook_trip_expenses', 'tripbook_trip_photos', 'tripbook_stops', 'tripbook_photos', 'tripbook_places', 'tripbook_travel', 'tripbook_users', 'tripbook_clients', 'tripbook_push_results'];

	private IDBConnection $connection;
	private PushService $push;
	private VersionClock $clock;
	private SyncClientRepository $clients;
	private string $userId;
	private string $otherUserId;
	private string $clientId;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->push = Server::get(PushService::class);
		$this->clock = Server::get(VersionClock::class);
		$this->clients = Server::get(SyncClientRepository::class);
		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'push-' . $suffix;
		$this->otherUserId = 'push-other-' . $suffix;
		$this->clientId = Uuid::v7();
	}

	protected function tearDown(): void {
		while ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		// Pending after-commit work must not leak into the next test.
		Server::get(AfterCommit::class)->discardSince(0);
		foreach (self::TABLES as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->in('user_id', $qb->createNamedParameter([$this->userId, $this->otherUserId], IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return array{mutationId: int, type: string, id: string, op: string, baseVersion: ?int, fields: array<string, mixed>}
	 */
	private static function mutation(int $mutationId, string $type, string $id, array $fields = [], string $op = 'upsert', ?int $baseVersion = null): array {
		return ['mutationId' => $mutationId, 'type' => $type, 'id' => $id, 'op' => $op, 'baseVersion' => $baseVersion, 'fields' => $fields];
	}

	private function lastMutationId(): int {
		$client = $this->clients->find($this->clientId);
		$this->assertNotNull($client);
		return $client->lastMutationId;
	}

	public function testAppliesInOrderAndRecordsLastMutationId(): void {
		$place = Uuid::v7();
		$collection = Uuid::v7();
		$membership = Uuid::v7();

		$response = $this->push->push($this->userId, $this->clientId, [
			self::mutation(5, 'place', $place, ['name' => 'Lago']),
			self::mutation(6, 'collection', $collection, ['name' => 'Norte']),
			// Depends on the two previous ones: only works if they were applied first.
			self::mutation(9, 'membership', $membership, ['placeId' => $place, 'collectionId' => $collection]),
		]);

		$this->assertSame(9, $response['lastMutationId']);
		$this->assertSame([5, 6, 9], array_column($response['results'], 'mutationId'));
		$this->assertSame(['applied', 'applied', 'applied'], array_column($response['results'], 'status'));
		$this->assertSame([1, 2, 3], array_column($response['results'], 'version'));
		foreach ($response['results'] as $result) {
			$this->assertNull($result['reason']);
			$this->assertSame([], $result['conflictFields']);
			$this->assertIsArray($result['server']);
		}
		$this->assertSame('Lago', $response['results'][0]['server']['name'] ?? null);

		$client = $this->clients->find($this->clientId);
		$this->assertNotNull($client);
		$this->assertSame($this->userId, $client->userId);
		$this->assertSame(9, $client->lastMutationId);
	}

	public function testCategoriesArePushedAndDeletingOneMovesItsPlacesToGeneral(): void {
		$category = Uuid::v7();
		$place = Uuid::v7();

		$response = $this->push->push($this->userId, $this->clientId, [
			self::mutation(1, 'category', $category, ['name' => 'Viewpoints', 'icon' => 'binoculars', 'color' => 'teal']),
			self::mutation(2, 'place', $place, ['name' => 'Mirador', 'category' => $category]),
			self::mutation(3, 'place', Uuid::v7(), ['name' => 'Elsewhere', 'category' => Uuid::v7()]),
			self::mutation(4, 'category', $category, [], 'delete'),
		]);

		$this->assertSame(['applied', 'applied', 'rejected', 'applied'], array_column($response['results'], 'status'));
		$this->assertSame('validation', $response['results'][2]['reason']);
		$this->assertSame('binoculars', $response['results'][0]['server']['icon'] ?? null);
		$moved = Server::get(PlaceRepository::class)->findOwned($this->userId, $place);
		$this->assertSame('general', $moved?->category);
		$this->assertSame($response['results'][3]['version'], $moved->version);
	}

	public function testStopsArePushedIntoATripPushedBefore(): void {
		$trip = Uuid::v7();
		$stop = Uuid::v7();

		$response = $this->push->push($this->userId, $this->clientId, [
			self::mutation(1, 'trip', $trip, ['name' => 'Iceland']),
			self::mutation(2, 'stop', $stop, ['tripId' => $trip, 'name' => 'Geysir']),
			self::mutation(3, 'stop', Uuid::v7(), ['tripId' => Uuid::v7()]),
		]);

		$this->assertSame(['applied', 'applied', 'rejected'], array_column($response['results'], 'status'));
		$this->assertSame('Geysir', $response['results'][1]['server']['name'] ?? null);
		$this->assertSame('not_found', $response['results'][2]['reason']);
	}

	public function testTripsArePushedButTripPhotosOnlyChange(): void {
		$trip = Uuid::v7();
		$photo = TripPhotoRows::insert($this->userId, Uuid::v7());

		$response = $this->push->push($this->userId, $this->clientId, [
			self::mutation(1, 'trip', $trip, ['name' => 'Iceland', 'startDate' => '2026-08-12']),
			self::mutation(2, 'tripPhoto', Uuid::v7(), ['hidden' => false]),
			self::mutation(3, 'tripPhoto', $photo, ['hidden' => true], 'upsert', 1_000_000),
		]);

		$this->assertSame(['applied', 'rejected', 'applied'], array_column($response['results'], 'status'));
		$this->assertSame('2026-08-12', $response['results'][0]['server']['startDate'] ?? null);
		$this->assertSame(['type' => 'trip photos are created by the server'], $response['results'][1]['server']['errors'] ?? null);
		$this->assertTrue($response['results'][2]['server']['hidden'] ?? null);
	}

	public function testReplayedBatchIsNotAppliedTwice(): void {
		$place = Uuid::v7();
		$batch = [
			self::mutation(1, 'place', $place, ['name' => 'A']),
			self::mutation(2, 'place', $place, ['name' => 'B'], 'upsert', 1),
			self::mutation(3, 'place', $place, [], 'delete'),
		];

		$first = $this->push->push($this->userId, $this->clientId, $batch);
		$this->assertSame(['applied', 'applied', 'applied'], array_column($first['results'], 'status'));
		$this->assertSame(3, $this->clock->current($this->userId));

		$second = $this->push->push($this->userId, $this->clientId, $batch);

		// The user's version moved once per mutation, not twice.
		$this->assertSame(3, $this->clock->current($this->userId));
		$this->assertSame(3, $second['lastMutationId']);
		// The original results are replayed, flagged.
		foreach ($second['results'] as $i => $result) {
			$this->assertTrue($result['replayed']);
			$this->assertFalse($first['results'][$i]['replayed']);
			$result['replayed'] = false;
			$this->assertSame($first['results'][$i], $result);
		}
	}

	public function testTheReplayOfALargeAppliedResultComesWithoutItsRow(): void {
		$batch = [self::mutation(1, 'place', Uuid::v7(), ['name' => 'A', 'description' => str_repeat('long ', 2000)])];

		$first = $this->push->push($this->userId, $this->clientId, $batch)['results'][0];
		$replay = $this->push->push($this->userId, $this->clientId, $batch)['results'][0];

		$this->assertNotNull($first['server']);
		$this->assertSame(['applied', $first['version'], null, true], [$replay['status'], $replay['version'], $replay['server'], $replay['replayed']]);
	}

	public function testLostResponseReplaysTheOriginalConflictDuplicateAndValidation(): void {
		$place = Uuid::v7();
		$collection = Uuid::v7();
		$setup = $this->push->push($this->userId, Uuid::v7(), [
			self::mutation(1, 'place', $place, ['name' => 'Server']),
			self::mutation(2, 'collection', $collection, ['name' => 'C']),
			self::mutation(3, 'membership', Uuid::v7(), ['placeId' => $place, 'collectionId' => $collection]),
			self::mutation(4, 'place', $place, ['name' => 'Server 2'], 'upsert', 1),
		]);
		$this->assertSame(4, $setup['lastMutationId']);

		$batch = [
			self::mutation(1, 'place', $place, ['name' => 'Phone', 'rating' => 3], 'upsert', 1),
			self::mutation(2, 'membership', Uuid::v7(), ['placeId' => $place, 'collectionId' => $collection]),
			self::mutation(3, 'place', Uuid::v7(), ['name' => '']),
		];
		$first = $this->push->push($this->userId, $this->clientId, $batch);
		$this->assertSame(['conflict', 'rejected', 'rejected'], array_column($first['results'], 'status'));
		$this->assertSame([null, 'duplicate', 'validation'], array_column($first['results'], 'reason'));
		$version = $this->clock->current($this->userId);

		// The response was lost: the client resends the same batch.
		$again = $this->push->push($this->userId, $this->clientId, $batch);

		$this->assertSame($version, $this->clock->current($this->userId), 'nothing applied twice');
		$this->assertSame(3, $again['lastMutationId']);
		foreach ($first['results'] as $i => $original) {
			$replay = $again['results'][$i];
			$this->assertTrue($replay['replayed']);
			$replay['replayed'] = false;
			$this->assertSame($original, $replay);
		}
		$this->assertSame(['name'], $again['results'][0]['conflictFields']);
		$this->assertSame('Server 2', $again['results'][0]['server']['name'] ?? null);
		$this->assertArrayHasKey('name', $again['results'][2]['server']['errors'] ?? []);
	}

	public function testReplayWithoutStoredResultFallsBackToExpired(): void {
		$this->push->push($this->userId, $this->clientId, [
			self::mutation(1, 'place', Uuid::v7(), ['name' => 'A']),
			// Rejected mutation: once purged, replay must not pretend it was applied.
			self::mutation(2, 'place', Uuid::v7(), ['name' => '']),
		]);
		// The stored results were purged (older than the retention).
		$qb = $this->connection->getQueryBuilder();
		$qb->delete('tripbook_push_results')
			->where($qb->expr()->eq('client_id', $qb->createNamedParameter($this->clientId)))
			->executeStatement();

		$replay = $this->push->push($this->userId, $this->clientId, [
			self::mutation(1, 'place', Uuid::v7(), ['name' => 'A']),
			self::mutation(2, 'place', Uuid::v7(), ['name' => '']),
		]);

		$this->assertSame([
			[
				'mutationId' => 1,
				'status' => PushService::STATUS_EXPIRED,
				'version' => null,
				'reason' => PushService::REASON_RESULT_PURGED,
				'conflictFields' => [],
				'server' => null,
				'replayed' => true,
			],
			[
				'mutationId' => 2,
				'status' => PushService::STATUS_EXPIRED,
				'version' => null,
				'reason' => PushService::REASON_RESULT_PURGED,
				'conflictFields' => [],
				'server' => null,
				'replayed' => true,
			],
		], $replay['results']);
	}

	public function testPartiallyAppliedBatchResumesAfterTheLastRecordedMutation(): void {
		$a = Uuid::v7();
		$b = Uuid::v7();
		$this->push->push($this->userId, $this->clientId, [self::mutation(1, 'place', $a, ['name' => 'A'])]);

		$response = $this->push->push($this->userId, $this->clientId, [
			self::mutation(1, 'place', $a, ['name' => 'A']),
			self::mutation(2, 'place', $b, ['name' => 'B']),
		]);

		$this->assertSame([true, false], array_column($response['results'], 'replayed'));
		$this->assertSame([1, 2], array_column($response['results'], 'version'));
		$this->assertSame(2, $response['lastMutationId']);
		$this->assertSame(2, $this->clock->current($this->userId));
	}

	public function testClientIdOfAnotherUserIsForbidden(): void {
		$this->push->push($this->otherUserId, $this->clientId, [self::mutation(1, 'place', Uuid::v7(), ['name' => 'X'])]);

		try {
			$this->push->push($this->userId, $this->clientId, [self::mutation(2, 'place', Uuid::v7(), ['name' => 'Y'])]);
			$this->fail('expected ClientForbidden');
		} catch (ClientForbidden) {
		}

		$this->assertSame(0, $this->clock->current($this->userId));
		$client = $this->clients->find($this->clientId);
		$this->assertNotNull($client);
		$this->assertSame($this->otherUserId, $client->userId);
		$this->assertSame(1, $client->lastMutationId);
	}

	public function testNonIncreasingMutationIdsAreRejectedUpfront(): void {
		try {
			$this->push->push($this->userId, $this->clientId, [
				self::mutation(1, 'place', Uuid::v7(), ['name' => 'A']),
				self::mutation(3, 'place', Uuid::v7(), ['name' => 'B']),
				self::mutation(3, 'place', Uuid::v7(), ['name' => 'C']),
			]);
			$this->fail('expected ValidationFailed');
		} catch (ValidationFailed $e) {
			$this->assertArrayHasKey('mutations.2.mutationId', $e->errors);
		}

		// Nothing was applied, not even the valid first mutation, and the client was not registered.
		$this->assertSame(0, $this->clock->current($this->userId));
		$this->assertNull($this->clients->find($this->clientId));
	}

	public function testRejectedMutationStillAdvancesCursor(): void {
		$tooLong = str_repeat('x', 256);
		$response = $this->push->push($this->userId, $this->clientId, [
			self::mutation(1, 'place', Uuid::v7(), ['name' => $tooLong]),
			self::mutation(2, 'place', 'not-a-uuid', ['name' => 'A']),
			self::mutation(3, 'place', Uuid::v7(), [], 'delete'),
		]);

		$this->assertSame(['rejected', 'rejected', 'rejected'], array_column($response['results'], 'status'));
		$this->assertSame(['validation', 'invalid_id', 'not_found'], array_column($response['results'], 'reason'));
		$this->assertSame([null, null, null], array_column($response['results'], 'version'));
		$this->assertArrayHasKey('name', $response['results'][0]['server']['errors'] ?? []);
		$this->assertSame(3, $response['lastMutationId']);
		$this->assertSame(3, $this->lastMutationId());
		// Rejections consume no version.
		$this->assertSame(0, $this->clock->current($this->userId));

		// A rejected mutation is not retried: resending it replays the original rejection.
		$replay = $this->push->push($this->userId, $this->clientId, [self::mutation(1, 'place', Uuid::v7(), ['name' => 'fixed'])]);
		$this->assertSame('validation', $replay['results'][0]['reason']);
		$this->assertTrue($replay['results'][0]['replayed']);
		$this->assertSame(0, $this->clock->current($this->userId));
	}

	public function testConflictIsReportedWithServerStateAndRecorded(): void {
		$place = Uuid::v7();
		$this->push->push($this->userId, $this->clientId, [self::mutation(1, 'place', $place, ['name' => 'A'])]);
		$this->push->push($this->userId, $this->clientId, [self::mutation(2, 'place', $place, ['name' => 'B'], 'upsert', 1)]);

		// A second device that only saw version 1 renames it too and changes the rating.
		$otherDevice = Uuid::v7();
		$response = $this->push->push($this->userId, $otherDevice, [self::mutation(1, 'place', $place, ['name' => 'C', 'rating' => 4], 'upsert', 1)]);

		$result = $response['results'][0];
		$this->assertSame('conflict', $result['status']);
		$this->assertSame(['name'], $result['conflictFields']);
		$this->assertSame(3, $result['version']);
		$this->assertSame('B', $result['server']['name'] ?? null);
		$this->assertSame(4, $result['server']['rating'] ?? null);
		$this->assertSame(1, $response['lastMutationId']);
	}

	public function testEmptyBatchRegistersTheClientAndReportsItsState(): void {
		$response = $this->push->push($this->userId, $this->clientId, []);

		$this->assertSame(['results' => [], 'lastMutationId' => 0], $response);
		$this->assertSame(0, $this->lastMutationId());
	}

	public function testLastSeenIsUpdatedOnEveryPush(): void {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('now')->willReturnOnConsecutiveCalls(
			new \DateTimeImmutable('2026-01-01T10:00:00+00:00'),
			new \DateTimeImmutable('2026-01-02T10:00:00+00:00'),
		);
		$push = $this->service($time);

		$push->push($this->userId, $this->clientId, []);
		$this->assertSame('2026-01-01T10:00:00+00:00', $this->clients->find($this->clientId)?->lastSeen->format(DATE_ATOM));

		$push->push($this->userId, $this->clientId, []);
		$this->assertSame('2026-01-02T10:00:00+00:00', $this->clients->find($this->clientId)?->lastSeen->format(DATE_ATOM));
	}

	public function testUnexpectedErrorStopsTheBatchAndKeepsProgress(): void {
		$a = Uuid::v7();
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');
		// now() is called when the client is registered and each time a mutation is recorded
		// (after EntityWriter applied it): the third call fails while recording mutation 2.
		$time = $this->createMock(ITimeFactory::class);
		$calls = 0;
		$time->method('now')->willReturnCallback(static function () use (&$calls): \DateTimeImmutable {
			if (++$calls === 3) {
				throw new \RuntimeException('database went away');
			}
			return new \DateTimeImmutable('2026-01-01T10:00:00+00:00');
		});
		$push = $this->service($time, $logger);

		$response = $push->push($this->userId, $this->clientId, [
			self::mutation(1, 'place', $a, ['name' => 'A']),
			self::mutation(2, 'place', Uuid::v7(), ['name' => 'B']),
			self::mutation(3, 'place', Uuid::v7(), ['name' => 'C']),
		]);

		$this->assertSame([1], array_column($response['results'], 'mutationId'));
		$this->assertSame(1, $response['lastMutationId']);
		$this->assertSame(1, $this->lastMutationId());
		// Mutation 2 was rolled back together with its (failed) recording.
		$this->assertSame(1, $this->clock->current($this->userId));
		$this->assertFalse($this->connection->inTransaction());

		// The client retries the rest.
		$retry = $this->push->push($this->userId, $this->clientId, [
			self::mutation(2, 'place', Uuid::v7(), ['name' => 'B']),
			self::mutation(3, 'place', Uuid::v7(), ['name' => 'C']),
		]);
		$this->assertSame(['applied', 'applied'], array_column($retry['results'], 'status'));
		$this->assertSame(3, $retry['lastMutationId']);
	}

	/**
	 * @return iterable<string, array{array<array-key, mixed>, string}>
	 */
	public static function malformedBatches(): iterable {
		$ok = ['mutationId' => 1, 'type' => 'place', 'id' => Uuid::v7(), 'op' => 'upsert', 'baseVersion' => null, 'fields' => ['name' => 'A']];
		$with = static fn (array $changes): array => [array_merge($ok, $changes)];
		$without = static function (string $key) use ($ok): array {
			$m = $ok;
			unset($m[$key]);
			return [$m];
		};

		yield 'not a list' => [['a' => $ok], 'mutations'];
		yield 'too many' => [array_map(static fn (int $i): array => array_merge($ok, ['mutationId' => $i]), range(1, 201)), 'mutations'];
		yield 'entry not an object' => [['x'], 'mutations.0'];
		yield 'missing mutationId' => [$without('mutationId'), 'mutations.0.mutationId'];
		yield 'zero mutationId' => [$with(['mutationId' => 0]), 'mutations.0.mutationId'];
		yield 'string mutationId' => [$with(['mutationId' => '1']), 'mutations.0.mutationId'];
		yield 'decreasing mutationId' => [[$ok, array_merge($ok, ['mutationId' => 0])], 'mutations.1.mutationId'];
		yield 'missing type' => [$without('type'), 'mutations.0.type'];
		yield 'missing id' => [$without('id'), 'mutations.0.id'];
		yield 'integer id' => [$with(['id' => 5]), 'mutations.0.id'];
		yield 'missing op' => [$without('op'), 'mutations.0.op'];
		yield 'unknown op' => [$with(['op' => 'patch']), 'mutations.0.op'];
		yield 'fields a list' => [$with(['fields' => ['a', 'b']]), 'mutations.0.fields'];
		yield 'fields a string' => [$with(['fields' => 'x']), 'mutations.0.fields'];
		yield 'baseVersion a string' => [$with(['baseVersion' => '3']), 'mutations.0.baseVersion'];
		yield 'baseVersion negative' => [$with(['baseVersion' => -1]), 'mutations.0.baseVersion'];
	}

	#[DataProvider('malformedBatches')]
	public function testMalformedBatchesAreRejectedUpfront(array $mutations, string $errorKey): void {
		try {
			/** @psalm-suppress MixedArgument deliberately malformed input */
			$this->push->push($this->userId, $this->clientId, $mutations);
			$this->fail('expected ValidationFailed');
		} catch (ValidationFailed $e) {
			$this->assertArrayHasKey($errorKey, $e->errors, json_encode($e->errors) ?: '');
		}
		$this->assertSame(0, $this->clock->current($this->userId));
		$this->assertNull($this->clients->find($this->clientId));
	}

	public function testClientIdMustBeAUuidV7(): void {
		foreach (['', 'abc', strtoupper(Uuid::v7()), '6ba7b810-9dad-41d1-80b4-00c04fd430c8'] as $clientId) {
			try {
				$this->push->push($this->userId, $clientId, []);
				$this->fail('expected ValidationFailed for ' . $clientId);
			} catch (ValidationFailed $e) {
				$this->assertArrayHasKey('clientId', $e->errors);
			}
		}
	}

	public function testOptionalKeysDefault(): void {
		$response = $this->push->push($this->userId, $this->clientId, [
			['mutationId' => 1, 'type' => 'place', 'id' => Uuid::v7(), 'op' => 'upsert', 'fields' => ['name' => 'A']],
			['mutationId' => 2, 'type' => 'place', 'id' => Uuid::v7(), 'op' => 'delete'],
		]);

		$this->assertSame(['applied', 'rejected'], array_column($response['results'], 'status'));
		$this->assertSame(2, $response['lastMutationId']);
	}

	private function service(?ITimeFactory $time = null, ?LoggerInterface $logger = null): PushService {
		return new PushService(
			Server::get(IDBConnection::class),
			Server::get(EntityWriter::class),
			$this->clients,
			$time ?? Server::get(ITimeFactory::class),
			$logger ?? Server::get(LoggerInterface::class),
			Server::get(AfterCommit::class),
			Server::get(PushResultStore::class),
			Server::get(BookingAttachments::class),
		);
	}
}
