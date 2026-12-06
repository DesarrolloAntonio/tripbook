<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCA\Tripbook\Sync\ApplyResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Stored results of handled push mutations (table tripbook_push_results), keyed by
 * (client_id, mutation_id). PushService writes a result in the transaction that records the
 * mutation and replays it when the client resends the mutation.
 *
 * @psalm-type StoredResult = array{status: string, version: ?int, reason: ?string, conflictFields: list<string>, server: ?array<string, mixed>}
 */
final class PushResultStore {
	public const string TABLE = 'tripbook_push_results';

	/** Results are kept this long, then purged by the PurgeTombstones job. */
	public const int RETENTION_DAYS = 30;

	/**
	 * An applied result larger than this is stored without its row (a long description would
	 * otherwise be kept once per edit for the whole retention): the replay then tells the
	 * client that it was applied and with which version, and the next pull brings the row.
	 */
	public const int MAX_APPLIED_RESULT_BYTES = 8192;
	/** Ids per IN list (Oracle limit). */
	private const int BATCH = 1000;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
	) {
	}

	/** @param StoredResult $result */
	public function save(string $clientId, int $mutationId, string $userId, array $result, \DateTimeImmutable $createdAt): void {
		$qb = $this->connection->getQueryBuilder();
		$qb->insert(self::TABLE)
			->values([
				'client_id' => $qb->createNamedParameter($clientId),
				'mutation_id' => $qb->createNamedParameter($mutationId, IQueryBuilder::PARAM_INT),
				'user_id' => $qb->createNamedParameter($userId),
				'result' => $qb->createNamedParameter(self::encoded($result)),
				'created_at' => $qb->createNamedParameter($createdAt, IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
			])
			->executeStatement();
	}

	/** @param StoredResult $result */
	private static function encoded(array $result): string {
		$flags = JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE;
		$json = json_encode($result, $flags);
		if ($result['status'] === ApplyResult::APPLIED && strlen($json) > self::MAX_APPLIED_RESULT_BYTES) {
			return json_encode(['server' => null] + $result, $flags);
		}
		return $json;
	}

	/** @return StoredResult|null null when there is none (never stored, or purged) or it is unreadable */
	public function find(string $clientId, int $mutationId): ?array {
		$qb = $this->connection->getQueryBuilder();
		$result = $qb->select('result')
			->from(self::TABLE)
			->where($qb->expr()->eq('client_id', $qb->createNamedParameter($clientId)))
			->andWhere($qb->expr()->eq('mutation_id', $qb->createNamedParameter($mutationId, IQueryBuilder::PARAM_INT)))
			->executeQuery();
		/** @var mixed $json */
		$json = $result->fetchOne();
		$result->closeCursor();
		if (!is_string($json)) {
			return null;
		}
		/** @var mixed $decoded */
		$decoded = json_decode($json, true);
		return self::stored($decoded);
	}

	public function deleteOlderThan(\DateTimeImmutable $cutoff): void {
		$qb = $this->connection->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->lt('created_at', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_DATETIME_IMMUTABLE)))
			->executeStatement();
	}

	/** @param list<string> $clientIds */
	public function deleteForClients(array $clientIds): void {
		foreach (array_chunk($clientIds, self::BATCH) as $chunk) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete(self::TABLE)
				->where($qb->expr()->in('client_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
	}

	/** @return StoredResult|null */
	private static function stored(mixed $value): ?array {
		if (!is_array($value)) {
			return null;
		}
		/** @var mixed $status */
		$status = $value['status'] ?? null;
		/** @var mixed $version */
		$version = $value['version'] ?? null;
		/** @var mixed $reason */
		$reason = $value['reason'] ?? null;
		/** @var mixed $conflictFields */
		$conflictFields = $value['conflictFields'] ?? [];
		/** @var mixed $server */
		$server = $value['server'] ?? null;
		if (!is_string($status) || !($version === null || is_int($version)) || !($reason === null || is_string($reason))
			|| !is_array($conflictFields) || !array_is_list($conflictFields) || !($server === null || is_array($server))) {
			return null;
		}
		$fields = [];
		/** @var mixed $field */
		foreach ($conflictFields as $field) {
			if (!is_string($field)) {
				return null;
			}
			$fields[] = $field;
		}
		$map = [];
		/** @var mixed $item */
		foreach ($server ?? [] as $key => $item) {
			/** @psalm-suppress MixedAssignment */
			$map[(string)$key] = $item;
		}
		return ['status' => $status, 'version' => $version, 'reason' => $reason, 'conflictFields' => $fields, 'server' => $server === null ? null : $map];
	}
}
