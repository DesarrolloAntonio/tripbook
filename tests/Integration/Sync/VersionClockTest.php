<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Sync;

use OCA\Tripbook\Sync\VersionClock;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class VersionClockTest extends TestCase {
	private IDBConnection $connection;
	private VersionClock $clock;
	/** @var list<string> */
	private array $userIds = [];

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->clock = Server::get(VersionClock::class);
	}

	protected function tearDown(): void {
		if ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		foreach ($this->userIds as $userId) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete('tripbook_users')
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
				->executeStatement();
		}
	}

	private function newUser(): string {
		$userId = 'vc-test-' . bin2hex(random_bytes(6));
		$this->userIds[] = $userId;
		return $userId;
	}

	private function next(string $userId): int {
		$this->connection->beginTransaction();
		$version = $this->clock->next($userId);
		$this->connection->commit();
		return $version;
	}

	public function testStartsAtOne(): void {
		$this->assertSame(1, $this->next($this->newUser()));
	}

	public function testIsMonotonicPerUser(): void {
		$a = $this->newUser();
		$b = $this->newUser();
		$this->assertSame(1, $this->next($a));
		$this->assertSame(2, $this->next($a));
		$this->assertSame(3, $this->next($a));
		$this->assertSame(1, $this->next($b));
	}

	public function testThrowsOutsideTransaction(): void {
		$this->expectException(\LogicException::class);
		$this->clock->next($this->newUser());
	}

	public function testCurrent(): void {
		$userId = $this->newUser();
		$this->assertSame(0, $this->clock->current($userId));
		$this->next($userId);
		$this->next($userId);
		$this->assertSame(2, $this->clock->current($userId));
	}
}
