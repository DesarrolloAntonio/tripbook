<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\UserMigration;

use OCA\Tripbook\BackgroundJob\LinkAttachmentFiles;
use OCA\Tripbook\Db\TripBooking;
use OCA\Tripbook\Db\TripBookingRepository;
use OCA\Tripbook\Db\TripExpense;
use OCA\Tripbook\Db\TripExpenseRepository;
use OCA\Tripbook\Service\PhotoFiles;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Validator\BookingValidator;
use OCA\Tripbook\Sync\Validator\ExpenseValidator;
use OCP\BackgroundJob\IJobList;
use Psr\Log\LoggerInterface;

/**
 * Links imported booking and expense attachments to the files the files migrator brought, by path.
 *
 * Runs in a background job after the user import finishes because the user's Files are imported
 * after Tripbook's data. Existing attachments on the entity are preserved (new resolved ids are
 * appended without duplicates); missing files are logged and skipped without stopping the rest.
 *
 * @psalm-type AttachmentRecord = array{type: 'booking'|'expense', id: string, paths: list<string>}
 */
final class AttachmentFileLinker {
	/** Records per job, so that the job's arguments stay small. */
	private const int RECORDS_PER_JOB = 100;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IJobList $jobs,
		private readonly PhotoFiles $photoFiles,
		private readonly TripBookingRepository $bookings,
		private readonly TripExpenseRepository $expenses,
		private readonly EntityWriter $writer,
		private readonly LoggerInterface $logger,
	) {
	}

	/** @param list<AttachmentRecord> $records */
	public function queue(string $userId, array $records): void {
		foreach (array_chunk($records, self::RECORDS_PER_JOB) as $chunk) {
			$this->jobs->add(LinkAttachmentFiles::class, ['userId' => $userId, 'records' => $chunk]);
		}
	}

	/** @param list<AttachmentRecord> $records */
	public function link(string $userId, array $records): void {
		foreach ($records as $record) {
			try {
				$this->linkOne($userId, $record['type'], $record['id'], $record['paths']);
			} catch (\Throwable $e) {
				$this->logger->warning('Could not link imported attachments for {type} {entityId} of {userId}: {reason}', [
					'app' => 'tripbook',
					'type' => $record['type'],
					'entityId' => $record['id'],
					'userId' => $userId,
					'reason' => $e->getMessage(),
				]);
			}
		}
	}

	/**
	 * @param 'booking'|'expense' $type
	 * @param list<string> $paths
	 */
	private function linkOne(string $userId, string $type, string $id, array $paths): void {
		$entity = $type === EntityType::Booking->value
			? $this->bookings->findOwned($userId, $id)
			: $this->expenses->findOwned($userId, $id);
		if (!$entity instanceof TripBooking && !$entity instanceof TripExpense) {
			return;
		}
		if ($entity->deleted) {
			return;
		}

		$maxAttachments = $type === EntityType::Booking->value
			? BookingValidator::MAX_ATTACHMENTS
			: ExpenseValidator::MAX_ATTACHMENTS;

		$merged = $entity->fileIds;
		foreach ($paths as $path) {
			if (count($merged) >= $maxAttachments) {
				break;
			}
			$file = $this->photoFiles->findByPath($userId, $path);
			if ($file === null) {
				$this->logger->warning('Imported {type} {entityId} of {userId} is missing attachment {path}', [
					'app' => 'tripbook',
					'type' => $type,
					'entityId' => $id,
					'userId' => $userId,
					'path' => $path,
				]);
				continue;
			}
			$fileId = $file->getId();
			if (!in_array($fileId, $merged, true)) {
				$merged[] = $fileId;
			}
		}

		if ($merged === $entity->fileIds) {
			return;
		}

		$result = $this->writer->apply($userId, new Mutation($type, $id, Mutation::UPSERT, $entity->version, ['fileIds' => $merged]));
		if ($result->status !== ApplyResult::APPLIED) {
			$this->logger->warning('Could not save imported attachments for {type} {entityId} of {userId}: {status}', [
				'app' => 'tripbook',
				'type' => $type,
				'entityId' => $id,
				'userId' => $userId,
				'status' => $result->status,
			]);
		}
	}
}
