<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\ResponseDefinitions;

/**
 * Hydrates read-only `attachments` metadata for bookings from their stored `fileIds` using
 * Nextcloud Files. Never call inside a DB transaction (Nextcloud Files lookups may set up
 * user mounts).
 *
 * @psalm-import-type TripbookBookingAttachment from ResponseDefinitions
 */
final class BookingAttachments {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PhotoFiles $files,
	) {
	}

	/**
	 * @param list<int> $fileIds
	 * @return list<TripbookBookingAttachment>
	 */
	public function resolve(string $userId, array $fileIds): array {
		$attachments = [];
		foreach ($fileIds as $fileId) {
			$file = $this->files->find($userId, $fileId);
			$attachments[] = $file === null
				? ['fileId' => $fileId, 'name' => '', 'mime' => null, 'size' => null, 'etag' => null, 'missing' => true]
				: [
					'fileId' => $fileId,
					'name' => $file->getName(),
					'mime' => $file->getMimetype(),
					'size' => (int)$file->getSize(),
					'etag' => $file->getEtag(),
					'missing' => false,
				];
		}
		return $attachments;
	}

	/**
	 * Attaches hydrated `attachments` to a serialized booking row.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	public function hydrateRow(string $userId, array $row): array {
		$ids = [];
		/** @var mixed $rawIds */
		$rawIds = $row['fileIds'] ?? [];
		if (is_array($rawIds)) {
			/** @var mixed $entry */
			foreach ($rawIds as $entry) {
				if (is_int($entry) && $entry > 0) {
					$ids[] = $entry;
				}
			}
		}
		$row['fileIds'] = $ids;
		$row['attachments'] = $this->resolve($userId, $ids);
		return $row;
	}
}
