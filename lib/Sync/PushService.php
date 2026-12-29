<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\PushResultStore;
use OCA\Tripbook\Db\SyncClient;
use OCA\Tripbook\Db\SyncClientRepository;
use OCA\Tripbook\Exception\ClientForbidden;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Service\BookingAttachments;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Upload half of the sync protocol: applies a client's batch of mutations in order.
 *
 * Idempotency: every client (installation) has a clientId and numbers its mutations with a
 * strictly increasing mutationId. The server keeps the last mutationId it recorded per
 * client; a mutation at or below it was already handled and is not applied again: the
 * response replays the result stored when it was handled (flagged `replayed`), or
 * expired/result_purged once that stored result was purged (after 30 days). Each mutation
 * runs in its own transaction together with the update of last_mutation_id and the stored
 * result, so "applied" and "recorded" commit (or roll back) together. A rejected or
 * conflicting mutation is recorded too: the client must not resend it as a retry.
 *
 * @psalm-type PushMutation = array{mutationId: int, type: string, id: string, op: string, baseVersion: ?int, fields: array<string, mixed>}
 * @psalm-type PushResult = array{mutationId: int, status: string, version: ?int, reason: ?string, conflictFields: list<string>, server: ?array<string, mixed>, replayed: bool}
 * @psalm-type PushResponse = array{results: list<PushResult>, lastMutationId: int}
 */
final class PushService {
	public const int MAX_MUTATIONS = 200;
	public const int MAX_PAYLOAD_BYTES = 2 * 1024 * 1024;
	public const string STATUS_EXPIRED = 'expired';
	public const string REASON_RESULT_PURGED = 'result_purged';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly EntityWriter $writer,
		private readonly SyncClientRepository $clients,
		private readonly ITimeFactory $timeFactory,
		private readonly LoggerInterface $logger,
		private readonly AfterCommit $afterCommit,
		private readonly PushResultStore $results,
		private readonly BookingAttachments $bookingAttachments,
	) {
	}

	/**
	 * The whole request is validated before anything is applied. An unexpected error (DB)
	 * stops the batch: the results so far are returned with the real lastMutationId and the
	 * client resends the rest.
	 *
	 * @param list<array{mutationId: int, type: string, id: string, op: string, baseVersion?: ?int, fields?: array<string, mixed>}> $mutations
	 * @return PushResponse
	 * @throws ValidationFailed malformed request (nothing applied, client not registered)
	 * @throws ClientForbidden the clientId is registered to another user
	 * @throws \LogicException when called inside an open transaction
	 */
	public function push(string $userId, string $clientId, array $mutations): array {
		if ($this->connection->inTransaction()) {
			throw new \LogicException('PushService::push() commits each mutation and cannot run inside a transaction');
		}

		$batch = $this->validate($clientId, $mutations);
		$client = $this->claim($userId, $clientId);
		$last = $client->lastMutationId;

		$results = [];
		foreach ($batch as $mutation) {
			$mutationId = $mutation['mutationId'];
			$mark = $this->afterCommit->mark();
			$this->connection->beginTransaction();
			try {
				$recorded = $this->clients->lockLastMutationId($clientId);
				$last = max($last, $recorded);
				if ($mutationId <= $recorded) {
					$stored = $this->results->find($clientId, $mutationId);
					$this->connection->commit();
					if ($stored === null) {
						$results[] = self::expiredReplay($mutationId);
					} else {
						$results[] = [
							'mutationId' => $mutationId,
							...$this->hydrateServer($userId, $mutation['type'], $stored),
							'replayed' => true,
						];
					}
					continue;
				}

				// EntityWriter nests a savepoint: its own rollback (rejections, no-ops) leaves this
				// transaction open, so the mutation is still recorded below.
				$result = $this->writer->apply($userId, new Mutation(
					$mutation['type'],
					$mutation['id'],
					$mutation['op'],
					$mutation['baseVersion'],
					$mutation['fields'],
				));
				$stored = [
					'status' => $result->status,
					'version' => $result->version,
					'reason' => $result->reason,
					'conflictFields' => $result->conflictFields,
					'server' => $result->server,
				];
				$now = $this->now();
				$this->results->save($clientId, $mutationId, $userId, $stored, $now);
				$this->clients->recordMutation($clientId, $mutationId, $now);
				$this->connection->commit();
			} catch (\Throwable $e) {
				if ($this->connection->inTransaction()) {
					$this->connection->rollBack();
				}
				$this->afterCommit->discardSince($mark);
				$this->logger->error('Sync push of client {clientId} stopped at mutation {mutationId}: {message}', [
					'app' => 'tripbook',
					'clientId' => $clientId,
					'mutationId' => $mutationId,
					'message' => $e->getMessage(),
					'exception' => $e,
				]);
				break;
			}

			// Outside the transaction: file work deferred by cascades (e.g. trashing photo files)
			// and hydrating read-only booking attachments from Files.
			$this->afterCommit->run();
			$last = $mutationId;
			$results[] = ['mutationId' => $mutationId, ...$this->hydrateServer($userId, $mutation['type'], $stored), 'replayed' => false];
		}

		return ['results' => $results, 'lastMutationId' => $last];
	}

	/**
	 * Attaches read-only `attachments` to a booking's `server` payload outside any DB transaction.
	 *
	 * @param array{status: string, version: ?int, reason: ?string, conflictFields: list<string>, server: ?array<string, mixed>} $stored
	 * @return array{status: string, version: ?int, reason: ?string, conflictFields: list<string>, server: ?array<string, mixed>}
	 */
	private function hydrateServer(string $userId, string $type, array $stored): array {
		if (($type === EntityType::Booking->value || $type === EntityType::Expense->value) && is_array($stored['server']) && array_key_exists('fileIds', $stored['server'])) {
			$stored['server'] = $this->bookingAttachments->hydrateRow($userId, $stored['server']);
		}
		return $stored;
	}

	/**
	 * Replay of a handled mutation whose stored result was purged.
	 *
	 * @return PushResult
	 */
	private static function expiredReplay(int $mutationId): array {
		return [
			'mutationId' => $mutationId,
			'status' => self::STATUS_EXPIRED,
			'version' => null,
			'reason' => self::REASON_RESULT_PURGED,
			'conflictFields' => [],
			'server' => null,
			'replayed' => true,
		];
	}

	/**
	 * Registers an unknown clientId for the user, or checks that it is the user's, and
	 * updates last_seen.
	 *
	 * @throws ClientForbidden
	 */
	private function claim(string $userId, string $clientId): SyncClient {
		$now = $this->now();
		$client = $this->clients->find($clientId);
		if ($client === null) {
			$client = new SyncClient();
			$client->clientId = $clientId;
			$client->userId = $userId;
			$client->lastMutationId = 0;
			$client->lastSeen = $now;
			try {
				return $this->clients->insert($client);
			} catch (Exception $e) {
				if ($e->getReason() !== Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
					throw $e;
				}
			}
			// Registered concurrently (by this user's retry, or by someone else).
			$client = $this->clients->find($clientId) ?? throw new \RuntimeException('Sync client ' . $clientId . ' vanished');
		}

		if ($client->userId !== $userId) {
			throw new ClientForbidden($clientId);
		}
		$this->clients->touch($clientId, $now);
		return $client;
	}

	/** Server time, UTC, truncated to the second (the precision the DB keeps). */
	private function now(): \DateTimeImmutable {
		return new \DateTimeImmutable('@' . $this->timeFactory->now()->getTimestamp());
	}

	/**
	 * Checks the shape of the whole request and normalizes optional keys. Entity-level
	 * problems (unknown type, invalid id, invalid fields) are not checked here: they become
	 * per-mutation "rejected" results.
	 *
	 * @return list<PushMutation>
	 * @throws ValidationFailed
	 */
	private function validate(string $clientId, mixed $mutations): array {
		$errors = [];
		if (!Uuid::isV7($clientId)) {
			$errors['clientId'] = 'must be a lowercase UUID v7';
		}
		if (!is_array($mutations) || !array_is_list($mutations)) {
			throw new ValidationFailed($errors + ['mutations' => 'must be a list']);
		}
		if (count($mutations) > self::MAX_MUTATIONS) {
			throw new ValidationFailed($errors + ['mutations' => 'at most ' . self::MAX_MUTATIONS . ' mutations per request']);
		}

		$batch = [];
		$previous = 0;
		/** @psalm-suppress MixedAssignment checked by entry() */
		foreach ($mutations as $index => $entry) {
			$mutation = $this->entry('mutations.' . $index, $entry, $previous, $errors);
			if ($mutation !== null) {
				$batch[] = $mutation;
			}
		}

		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return $batch;
	}

	/**
	 * One mutation of the batch. Adds its problems to $errors and moves $previous to its
	 * mutationId when that one is valid.
	 *
	 * @param array<string, string> $errors
	 * @param-out array<string, string> $errors
	 * @return PushMutation|null null when invalid
	 */
	private function entry(string $key, mixed $entry, int &$previous, array &$errors): ?array {
		$entry = self::stringKeyed($entry);
		if ($entry === null) {
			$errors[$key] = 'must be an object';
			return null;
		}
		$valid = true;

		/** @var mixed $mutationId */
		$mutationId = $entry['mutationId'] ?? null;
		if (!is_int($mutationId) || $mutationId < 1) {
			$errors[$key . '.mutationId'] = 'must be a positive integer';
			$valid = false;
		} elseif ($mutationId <= $previous) {
			$errors[$key . '.mutationId'] = 'must be greater than the previous mutationId (' . $previous . ')';
			$valid = false;
		} else {
			$previous = $mutationId;
		}

		/** @var mixed $type */
		$type = $entry['type'] ?? null;
		if (!is_string($type) || $type === '') {
			$errors[$key . '.type'] = 'must be a non-empty string';
			$valid = false;
		}

		/** @var mixed $id */
		$id = $entry['id'] ?? null;
		if (!is_string($id) || $id === '') {
			$errors[$key . '.id'] = 'must be a non-empty string';
			$valid = false;
		}

		/** @var mixed $op */
		$op = $entry['op'] ?? null;
		if ($op !== Mutation::UPSERT && $op !== Mutation::DELETE) {
			$errors[$key . '.op'] = 'must be "upsert" or "delete"';
			$valid = false;
		}

		/** @var mixed $baseVersion */
		$baseVersion = $entry['baseVersion'] ?? null;
		if ($baseVersion !== null && (!is_int($baseVersion) || $baseVersion < 0)) {
			$errors[$key . '.baseVersion'] = 'must be null or a non-negative integer';
			$valid = false;
		}

		// A JSON object decodes to an array with string keys ({} to []); a list is not an object.
		/** @var mixed $fields */
		$fields = $entry['fields'] ?? [];
		$fieldMap = self::stringKeyed($fields);
		if ($fieldMap === null) {
			$errors[$key . '.fields'] = 'must be an object';
			$valid = false;
		}

		if (!$valid || !is_int($mutationId) || !is_string($type) || !is_string($id) || !is_string($op)
			|| !($baseVersion === null || is_int($baseVersion)) || $fieldMap === null) {
			return null;
		}
		return ['mutationId' => $mutationId, 'type' => $type, 'id' => $id, 'op' => $op, 'baseVersion' => $baseVersion, 'fields' => $fieldMap];
	}

	/** @return array<string, mixed>|null the array when it is a JSON object, else null */
	private static function stringKeyed(mixed $value): ?array {
		if (!is_array($value)) {
			return null;
		}
		$map = [];
		/** @var mixed $item */
		foreach ($value as $name => $item) {
			if (!is_string($name)) {
				return null;
			}
			/** @psalm-suppress MixedAssignment */
			$map[$name] = $item;
		}
		return $map;
	}
}
