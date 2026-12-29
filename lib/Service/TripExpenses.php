<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\TripExpense;
use OCA\Tripbook\Db\TripExpenseRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Exception\FileLocked;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\QuotaExceeded;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\ExpenseGuard;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Serializer;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\Validator\ExpenseValidator;
use OCP\Files\File;

/**
 * Manages per-trip expenses with optional booking links and zero-copy Nextcloud Files receipt
 * attachments.
 *
 * Every mutation flows through EntityWriter so REST and `/sync/push` share one validation,
 * versioning and tombstoning path. Deleting an expense never touches files in Nextcloud Files.
 *
 * @psalm-import-type TripbookExpense from ResponseDefinitions
 */
final class TripExpenses {
	/** @var list<'lodging'|'transport'|'food'|'activity'|'shopping'|'other'> */
	public const array CATEGORIES = ExpenseValidator::CATEGORIES;

	public const int MAX_EXPENSES_PER_TRIP = ExpenseGuard::MAX_EXPENSES_PER_TRIP;
	public const int MAX_ATTACHMENTS_PER_EXPENSE = ExpenseValidator::MAX_ATTACHMENTS;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
		private readonly TripExpenseRepository $expenses,
		private readonly PhotoFiles $files,
		private readonly BookingAttachments $attachments,
		private readonly EntityWriter $writer,
	) {
	}

	/**
	 * @return list<TripbookExpense>
	 * @throws NotFound
	 */
	public function listExpenses(string $userId, string $tripId): array {
		$this->requireLiveTrip($userId, $tripId);
		return array_map(
			fn (TripExpense $expense): array => $this->toArray($userId, $expense),
			$this->expenses->findLiveByTrip($userId, $tripId),
		);
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return TripbookExpense
	 * @throws NotFound|ValidationFailed
	 */
	public function create(string $userId, string $tripId, array $fields): array {
		$this->requireLiveTrip($userId, $tripId);
		$existing = $this->expenses->findLiveByTrip($userId, $tripId);
		$nextPos = $existing === [] ? 0 : (max(array_map(static fn (TripExpense $e): int => $e->position, $existing)) + 1);

		if (!array_key_exists('position', $fields) || $fields['position'] === null) {
			$fields['position'] = $nextPos;
		}
		$fields['tripId'] = $tripId;

		$result = $this->writer->apply($userId, new Mutation(
			EntityType::Expense->value,
			Uuid::v7(),
			Mutation::UPSERT,
			null,
			$fields,
		), true);

		$row = self::unwrapEntity($result);
		/** @var TripbookExpense */
		return $this->attachments->hydrateRow($userId, $row);
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return TripbookExpense
	 * @throws NotFound|ValidationFailed
	 */
	public function update(string $userId, string $tripId, string $expenseId, array $fields): array {
		$this->requireLiveTrip($userId, $tripId);
		$current = $this->expenses->findOwnedInTrip($userId, $tripId, $expenseId);
		if ($current === null) {
			throw new NotFound('Expense not found');
		}

		$result = $this->writer->apply($userId, new Mutation(
			EntityType::Expense->value,
			$expenseId,
			Mutation::UPSERT,
			$current->version,
			$fields,
		), true);

		$row = self::unwrapEntity($result);
		/** @var TripbookExpense */
		return $this->attachments->hydrateRow($userId, $row);
	}

	/**
	 * Soft-deletes an expense and returns the tombstone version. Attached Nextcloud Files stay
	 * untouched.
	 *
	 * @throws NotFound
	 */
	public function delete(string $userId, string $tripId, string $expenseId): int {
		$this->requireLiveTrip($userId, $tripId);
		$current = $this->expenses->findOwnedInTrip($userId, $tripId, $expenseId);
		if ($current === null) {
			throw new NotFound('Expense not found');
		}

		$result = $this->writer->apply($userId, new Mutation(
			EntityType::Expense->value,
			$expenseId,
			Mutation::DELETE,
			null,
			[],
		));
		return $result->version ?? $current->version;
	}

	/**
	 * Resolves a Nextcloud File attached to a specific live expense of the user.
	 *
	 * @throws NotFound
	 */
	public function findAttachmentFile(string $userId, string $tripId, string $expenseId, int $fileId): File {
		$this->requireLiveTrip($userId, $tripId);
		$expense = $this->expenses->findOwnedInTrip($userId, $tripId, $expenseId);
		if ($expense === null || !in_array($fileId, $expense->fileIds, true)) {
			throw new NotFound('Attachment not found');
		}
		$file = $this->files->find($userId, $fileId);
		if ($file === null) {
			throw new NotFound('Attachment file not found');
		}
		return $file;
	}

	/**
	 * Stores raw receipt bytes in Nextcloud Files (idempotently by name + SHA-256) and links
	 * the file to the expense through EntityWriter.
	 *
	 * @param resource $stream rewound stream of bytes
	 * @return TripbookExpense
	 * @throws NotFound|ValidationFailed|QuotaExceeded|FileLocked
	 */
	public function uploadAttachment(
		string $userId,
		string $tripId,
		string $expenseId,
		string $fileName,
		$stream,
		string $sha256,
	): array {
		$this->requireLiveTrip($userId, $tripId);
		$expense = $this->expenses->findOwnedInTrip($userId, $tripId, $expenseId);
		if ($expense === null) {
			throw new NotFound('Expense not found');
		}

		$file = $this->files->storeExpenseAttachment($userId, $expenseId, $fileName, $stream, $sha256);
		$fileId = $file->getId();

		$fresh = $this->expenses->findOwnedInTrip($userId, $tripId, $expenseId);
		if ($fresh === null) {
			throw new NotFound('Expense not found');
		}
		if (in_array($fileId, $fresh->fileIds, true)) {
			return $this->toArray($userId, $fresh);
		}

		$result = $this->writer->apply($userId, new Mutation(
			EntityType::Expense->value,
			$expenseId,
			Mutation::UPSERT,
			$fresh->version,
			['fileIds' => [...$fresh->fileIds, $fileId]],
		), true);

		$row = self::unwrapEntity($result);
		/** @var TripbookExpense */
		return $this->attachments->hydrateRow($userId, $row);
	}

	/** @throws NotFound */
	private function requireLiveTrip(string $userId, string $tripId): void {
		$trip = $this->trips->findOwned($userId, $tripId);
		if ($trip === null || $trip->deleted) {
			throw new NotFound('Trip not found');
		}
	}

	/**
	 * @return array<string, mixed>
	 * @throws NotFound|ValidationFailed
	 */
	private static function unwrapEntity(ApplyResult $result): array {
		if ($result->status === ApplyResult::APPLIED && is_array($result->server)) {
			return $result->server;
		}
		if ($result->reason === ApplyResult::REASON_VALIDATION) {
			/** @var array<string, string> $errors */
			$errors = is_array($result->server) && is_array($result->server['errors'] ?? null)
				? $result->server['errors']
				: ['fields' => 'invalid'];
			throw new ValidationFailed($errors);
		}
		throw new NotFound('Expense not found');
	}

	/** @return TripbookExpense */
	private function toArray(string $userId, TripExpense $expense): array {
		/** @var TripbookExpense */
		return $this->attachments->hydrateRow($userId, Serializer::toArray($expense));
	}
}
