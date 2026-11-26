<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * @template-extends AssignedIdRepository<SyncClient>
 */
final class SyncClientRepository extends AssignedIdRepository {
	public const string entityClass = SyncClient::class;

	private const string TABLE = 'tripbook_clients';

	public function find(string $clientId): ?SyncClient {
		try {
			return $this->findOneBy(['clientId' => $clientId]);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/** Sets last_seen only (never writes a possibly stale last_mutation_id). */
	public function touch(string $clientId, \DateTimeImmutable $lastSeen): void {
		$qb = $this->connection->getQueryBuilder();
		$qb->update(self::TABLE)
			->set('last_seen', $qb->createNamedParameter($lastSeen, IQueryBuilder::PARAM_DATETIME_IMMUTABLE))
			->where($qb->expr()->eq('client_id', $qb->createNamedParameter($clientId)))
			->executeStatement();
	}

	/**
	 * Locks the client row until the current transaction ends and returns its
	 * last_mutation_id, so that two concurrent pushes of the same client (a retry while the
	 * first request is still running) cannot both apply the same mutation.
	 *
	 * @throws \LogicException when no transaction is open or the row does not exist
	 */
	public function lockLastMutationId(string $clientId): int {
		if (!$this->connection->inTransaction()) {
			throw new \LogicException('lockLastMutationId() must be called inside a transaction');
		}

		// A no-op UPDATE takes the row lock on every database (SELECT ... FOR UPDATE is not
		// available through the query builder).
		$qb = $this->connection->getQueryBuilder();
		$qb->update(self::TABLE)
			->set('last_mutation_id', $qb->createFunction('last_mutation_id'))
			->where($qb->expr()->eq('client_id', $qb->createNamedParameter($clientId)))
			->executeStatement();

		$qb = $this->connection->getQueryBuilder();
		$result = $qb->select('last_mutation_id')
			->from(self::TABLE)
			->where($qb->expr()->eq('client_id', $qb->createNamedParameter($clientId)))
			->executeQuery();
		/** @var false|int|numeric-string $value */
		$value = $result->fetchOne();
		$result->closeCursor();
		if ($value === false) {
			throw new \LogicException('Sync client ' . $clientId . ' does not exist');
		}
		return (int)$value;
	}

	public function recordMutation(string $clientId, int $mutationId, \DateTimeImmutable $lastSeen): void {
		$qb = $this->connection->getQueryBuilder();
		$qb->update(self::TABLE)
			->set('last_mutation_id', $qb->createNamedParameter($mutationId, IQueryBuilder::PARAM_INT))
			->set('last_seen', $qb->createNamedParameter($lastSeen, IQueryBuilder::PARAM_DATETIME_IMMUTABLE))
			->where($qb->expr()->eq('client_id', $qb->createNamedParameter($clientId)))
			->executeStatement();
	}
}
