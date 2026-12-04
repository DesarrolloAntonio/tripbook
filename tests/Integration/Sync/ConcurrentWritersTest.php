<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Sync;

use OC\AppFramework\ORM\EntityManager;
use OC\DB\ConnectionAdapter;
use OC\DB\ConnectionFactory;
use OC\SystemConfig;
use OCA\Tripbook\Db\SyncClient;
use OCA\Tripbook\Db\SyncClientRepository;
use OCA\Tripbook\Sync\VersionClock;
use OCP\DB\Exception;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

/**
 * Two requests at the same time are two database connections: these tests hold a lock on one
 * and show that the other has to wait for it. The second connection gives up after a second
 * instead of waiting for ever, as the first one never commits while the test looks.
 */
final class ConcurrentWritersTest extends TestCase {
	/** How each database is told to stop waiting for a lock after a second. */
	private const array GIVE_UP_AFTER_A_SECOND = [
		IDBConnection::PLATFORM_MYSQL => 'SET SESSION innodb_lock_wait_timeout = 1',
		IDBConnection::PLATFORM_MARIADB => 'SET SESSION innodb_lock_wait_timeout = 1',
		IDBConnection::PLATFORM_POSTGRES => "SET lock_timeout = '1s'",
		IDBConnection::PLATFORM_SQLITE => 'PRAGMA busy_timeout = 1000',
	];

	private IDBConnection $first;
	private IDBConnection $second;
	private string $userId;
	private string $clientId;

	protected function setUp(): void {
		$this->first = Server::get(IDBConnection::class);
		$timeout = self::GIVE_UP_AFTER_A_SECOND[$this->first->getDatabaseProvider()] ?? null;
		if ($timeout === null) {
			$this->markTestSkipped('No lock timeout known for ' . $this->first->getDatabaseProvider());
		}
		$this->second = $this->anotherConnection();
		$this->second->executeStatement($timeout);

		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'concurrent-' . $suffix;
		$this->clientId = 'concurrent-client-' . $suffix;
	}

	protected function tearDown(): void {
		foreach ([$this->first, $this->second] as $connection) {
			if ($connection->inTransaction()) {
				$connection->rollBack();
			}
		}
		$this->second->close();
		foreach (['tripbook_users', 'tripbook_clients'] as $table) {
			$qb = $this->first->getQueryBuilder();
			$qb->delete($table)->where($qb->expr()->eq('user_id', $qb->createNamedParameter($this->userId)))->executeStatement();
		}
	}

	public function testAWriterWaitsForTheVersionAnotherOneHasNotCommitted(): void {
		$this->nextVersion($this->first, commit: true);
		$this->nextVersion($this->first, commit: false);

		$this->assertTrue($this->hasToWait(fn () => $this->nextVersion($this->second, commit: false)));
	}

	public function testTheWriterThatWaitedTakesTheVersionAfterTheCommittedOne(): void {
		$this->nextVersion($this->first, commit: true);
		$uncommitted = $this->nextVersion($this->first, commit: false);
		$this->first->commit();

		$this->assertSame($uncommitted + 1, $this->nextVersion($this->second, commit: true));
	}

	public function testASecondPushOfAClientWaitsForTheOneThatHoldsItsMutationRecord(): void {
		$client = new SyncClient();
		$client->clientId = $this->clientId;
		$client->userId = $this->userId;
		$client->lastMutationId = 4;
		$client->lastSeen = new \DateTimeImmutable();
		$this->clients($this->first)->insert($client);
		$this->first->beginTransaction();
		$this->clients($this->first)->lockLastMutationId($this->clientId);

		$this->assertTrue($this->hasToWait(fn () => $this->clients($this->second)->lockLastMutationId($this->clientId)));
	}

	private function nextVersion(IDBConnection $connection, bool $commit): int {
		$connection->beginTransaction();
		$version = (new VersionClock($connection))->next($this->userId);
		if ($commit) {
			$connection->commit();
		}
		return $version;
	}

	/** Whether `$write`, made on the second connection, runs into a lock and gives up. */
	private function hasToWait(\Closure $write): bool {
		if (!$this->second->inTransaction()) {
			$this->second->beginTransaction();
		}
		try {
			$write();
			return false;
		} catch (Exception) {
			return true;
		}
	}

	private function clients(IDBConnection $connection): SyncClientRepository {
		return new SyncClientRepository($connection, Server::get(EntityManager::class));
	}

	/** A connection of its own to the database of the instance, as another request would have. */
	private function anotherConnection(): IDBConnection {
		$config = Server::get(SystemConfig::class);
		$factory = new ConnectionFactory($config);
		/** @var string $type */
		$type = $config->getValue('dbtype', 'sqlite');
		return new ConnectionAdapter($factory->getConnection($type, $factory->createConnectionParams()));
	}
}
