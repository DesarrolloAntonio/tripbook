<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Listener;

use OCA\Tripbook\Db\AutofillRequest;
use OCA\Tripbook\Db\AutofillRequestRepository;
use OCA\Tripbook\Listener\UserDeletedListener;
use OCA\Tripbook\Service\SettingsService;
use OCA\Tripbook\Sync\PushService;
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

	private static function uuid(): string {
		$hex = bin2hex(random_bytes(16));
		$hex[12] = '7';
		$hex[16] = dechex(8 | (hexdec($hex[16]) & 3));
		return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
	}

	/** Rows of every kind: place, collection, membership, photo, travel, user state, client, push results. */
	private function fill(string $userId): void {
		$place = self::uuid();
		$collection = self::uuid();
		$response = Server::get(PushService::class)->push($userId, self::uuid(), [
			['mutationId' => 1, 'type' => 'place', 'id' => $place, 'op' => 'upsert', 'baseVersion' => null, 'fields' => ['name' => 'P']],
			['mutationId' => 2, 'type' => 'collection', 'id' => $collection, 'op' => 'upsert', 'baseVersion' => null, 'fields' => ['name' => 'C']],
			['mutationId' => 3, 'type' => 'membership', 'id' => self::uuid(), 'op' => 'upsert', 'baseVersion' => null, 'fields' => ['placeId' => $place, 'collectionId' => $collection]],
			['mutationId' => 4, 'type' => 'photo', 'id' => self::uuid(), 'op' => 'upsert', 'baseVersion' => null, 'fields' => ['placeId' => $place]],
		]);
		$this->assertSame(['applied', 'applied', 'applied', 'applied'], array_column($response['results'], 'status'));
		Server::get(SettingsService::class)->update($userId, ['photoFolder' => 'Trips']);
		$autofill = new AutofillRequest();
		$autofill->id = self::uuid();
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
