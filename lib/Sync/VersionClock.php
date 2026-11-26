<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCP\DB\Exception;
use OCP\IDBConnection;

/**
 * Per-user monotonically increasing version counter used for sync.
 */
final class VersionClock {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
	) {
	}

	/**
	 * Allocate the next version for the user. Must run inside an open
	 * transaction: the UPDATE row lock is held until commit, which serializes
	 * concurrent writers of the same user so versions become visible in order.
	 *
	 * @throws \LogicException when no transaction is open
	 */
	public function next(string $userId): int {
		if (!$this->connection->inTransaction()) {
			throw new \LogicException('VersionClock::next() must be called inside a transaction');
		}

		if ($this->increment($userId) === 0) {
			$this->createRow($userId);
		}

		$version = $this->current($userId);
		if ($version === 0) {
			throw new \RuntimeException('Version row vanished inside transaction for user ' . $userId);
		}
		return $version;
	}

	/** Current version of the user, 0 when unknown (no row is created). */
	public function current(string $userId): int {
		$qb = $this->connection->getQueryBuilder();
		$result = $qb->select('version')
			->from('tripbook_users')
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->executeQuery();
		/** @var false|int|numeric-string $value */
		$value = $result->fetchOne();
		$result->closeCursor();
		return $value === false ? 0 : (int)$value;
	}

	private function increment(string $userId): int {
		$qb = $this->connection->getQueryBuilder();
		return $qb->update('tripbook_users')
			->set('version', $qb->createFunction('version + 1'))
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)))
			->executeStatement();
	}

	/**
	 * First write of a user. A unique violation here means two first writes of
	 * the same user raced; we do not swallow it (it would abort the caller's
	 * transaction on Postgres anyway), the caller's transaction fails and the
	 * request can simply be retried.
	 */
	private function createRow(string $userId): void {
		$qb = $this->connection->getQueryBuilder();
		try {
			$qb->insert('tripbook_users')
				->values([
					'user_id' => $qb->createNamedParameter($userId),
					'version' => $qb->createNamedParameter(1),
				])
				->executeStatement();
		} catch (Exception $e) {
			if ($e->getReason() === Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw new \RuntimeException('Concurrent first write for user ' . $userId . '; retry the request', 0, $e);
			}
			throw $e;
		}
	}
}
