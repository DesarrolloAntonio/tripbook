<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Listener;

use OCA\Tripbook\Db\AutofillRequest;
use OCA\Tripbook\Db\AutofillRequestRepository;
use OCA\Tripbook\Db\TripRouteStore;
use OCA\Tripbook\Listener\UserDeletedListener;
use OCA\Tripbook\Service\SettingsService;
use OCA\Tripbook\Service\TripBookings;
use OCA\Tripbook\Service\TripChecklists;
use OCA\Tripbook\Service\TripExpenses;
use OCA\Tripbook\Service\TripShares;
use OCA\Tripbook\Sync\PushService;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Tests\Integration\TripPhotoRows;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class UserDeletedListenerTest extends TestCase {
	private IDBConnection $connection;
	private IUserManager $users;
	private string $userId;
	private string $otherUserId;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->users = Server::get(IUserManager::class);
		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'deleted-' . $suffix;
		$this->otherUserId = 'kept-' . $suffix;
		foreach ([$this->userId, $this->otherUserId] as $uid) {
			$this->assertNotFalse($this->users->createUser($uid, 'pw-' . bin2hex(random_bytes(8))));
		}
	}

	protected function tearDown(): void {
		while ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		foreach ([$this->userId, $this->otherUserId] as $uid) {
			$this->users->get($uid)?->delete();
		}
		foreach (UserDeletedListener::TABLES as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->in('user_id', $qb->createNamedParameter([$this->userId, $this->otherUserId], IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
	}

	/** Rows of every kind: place, collection, membership, photo, category, trip, stop, trip photo, travel, user state, client, push results. */
	private function fill(string $userId): void {
		$place = Uuid::v7();
		$collection = Uuid::v7();
		$trip = Uuid::v7();
		$response = Server::get(PushService::class)->push($userId, Uuid::v7(), [
			['mutationId' => 1, 'type' => 'place', 'id' => $place, 'op' => 'upsert', 'baseVersion' => null, 'fields' => ['name' => 'P']],
			['mutationId' => 2, 'type' => 'collection', 'id' => $collection, 'op' => 'upsert', 'baseVersion' => null, 'fields' => ['name' => 'C']],
			['mutationId' => 3, 'type' => 'membership', 'id' => Uuid::v7(), 'op' => 'upsert', 'baseVersion' => null, 'fields' => ['placeId' => $place, 'collectionId' => $collection]],
			['mutationId' => 4, 'type' => 'photo', 'id' => Uuid::v7(), 'op' => 'upsert', 'baseVersion' => null, 'fields' => ['placeId' => $place]],
			['mutationId' => 5, 'type' => 'category', 'id' => Uuid::v7(), 'op' => 'upsert', 'baseVersion' => null, 'fields' => ['name' => 'K']],
			['mutationId' => 6, 'type' => 'trip', 'id' => $trip, 'op' => 'upsert', 'baseVersion' => null, 'fields' => ['name' => 'T']],
			['mutationId' => 7, 'type' => 'stop', 'id' => Uuid::v7(), 'op' => 'upsert', 'baseVersion' => null, 'fields' => ['tripId' => $trip]],
		]);
		$this->assertSame(array_fill(0, 7, 'applied'), array_column($response['results'], 'status'));
		TripPhotoRows::insert($userId, $trip);
		Server::get(TripShares::class)->create($userId, $trip);
		Server::get(TripChecklists::class)->createItem($userId, $trip, 'Passport', 'Documents', 1);
		Server::get(TripChecklists::class)->createTemplate($userId, 'Weekend', [['category' => 'Documents', 'label' => 'Passport', 'quantity' => 1]]);
		Server::get(TripBookings::class)->create($userId, $trip, ['kind' => 'lodging', 'title' => 'Hotel Rey']);
		Server::get(TripExpenses::class)->create($userId, $trip, ['category' => 'food', 'title' => 'Dinner', 'amount' => 25.0, 'currency' => 'EUR']);
		Server::get(TripRouteStore::class)->save($userId, $trip, TripRouteStore::SCOPE_FULL, str_repeat('a', 64), [
			'distanceM' => 45_000,
			'segments' => [['kind' => 'road', 'coordinates' => [[-21.9, 64.1], [-20.3, 64.3]]]],
			'legs' => [['kind' => 'road', 'distanceM' => 45_000, 'durationS' => 2_400]],
		]);
		Server::get(SettingsService::class)->update($userId, ['photoFolder' => 'Trips']);
		$autofill = new AutofillRequest();
		$autofill->id = Uuid::v7();
		$autofill->userId = $userId;
		$autofill->query = 'tower';
		$autofill->lang = 'en';
		$autofill->createdAt = new \DateTimeImmutable();
		Server::get(AutofillRequestRepository::class)->insert($autofill);
		$qb = $this->connection->getQueryBuilder();
		$qb->insert('tripbook_travel')
			->values([
				'place_id' => $qb->createNamedParameter($place),
				'user_id' => $qb->createNamedParameter($userId),
				'status' => $qb->createNamedParameter('none'),
				'version' => $qb->createNamedParameter(9, IQueryBuilder::PARAM_INT),
			])
			->executeStatement();
	}

	private function rows(string $table, string $userId): int {
		$qb = $this->connection->getQueryBuilder();
		$result = $qb->select($qb->func()->count('*'))
			->from($table)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	public function testDeletingAUserDeletesAllItsRowsAndOnlyThose(): void {
		$this->fill($this->userId);
		$this->fill($this->otherUserId);
		foreach (UserDeletedListener::TABLES as $table) {
			$this->assertGreaterThan(0, $this->rows($table, $this->userId), $table . ' has rows before');
		}

		$user = $this->users->get($this->userId);
		$this->assertNotNull($user);
		$this->assertTrue($user->delete());

		foreach (UserDeletedListener::TABLES as $table) {
			$this->assertSame(0, $this->rows($table, $this->userId), $table);
			$this->assertGreaterThan(0, $this->rows($table, $this->otherUserId), $table . ' of another user is kept');
		}
		$this->assertFalse($this->connection->inTransaction());
	}
}
