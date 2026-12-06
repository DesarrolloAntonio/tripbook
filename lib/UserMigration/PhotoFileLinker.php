<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\UserMigration;

use OCA\Tripbook\BackgroundJob\LinkPhotoFiles;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Service\PhotoFiles;
use OCA\Tripbook\Service\PhotoService;
use OCP\BackgroundJob\IJobList;
use Psr\Log\LoggerInterface;

/**
 * Links imported photos to the files the files migrator brought, by path.
 *
 * It runs as a background job because the Files of the user only exist once the whole import
 * has finished. A photo without a file is a normal state of the app (an upload pending), so a
 * photo whose file is missing or cannot be used stays as it is and is logged; one photo's
 * failure never stops the others.
 *
 * The paths come from the archive, which is the user's own: a photo is linked to whatever
 * image of theirs the archive names (they may have moved or renamed the file before the
 * export), but never to the file of another photo.
 */
final class PhotoFileLinker {
	/** Photos per job, so that the job's arguments stay small. */
	private const int PHOTOS_PER_JOB = 100;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IJobList $jobs,
		private readonly PhotoFiles $photoFiles,
		private readonly PhotoRepository $photos,
		private readonly PhotoService $photoService,
		private readonly LoggerInterface $logger,
	) {
	}

	/** @param array<string, string> $paths photo id => path in the user's Files */
	public function queue(string $userId, array $paths): void {
		foreach (array_chunk($paths, self::PHOTOS_PER_JOB, true) as $chunk) {
			$this->jobs->add(LinkPhotoFiles::class, ['userId' => $userId, 'paths' => $chunk]);
		}
	}

	/** @param array<string, string> $paths photo id => path in the user's Files */
	public function link(string $userId, array $paths): void {
		foreach ($paths as $photoId => $path) {
			try {
				$file = $this->photoFiles->findByPath($userId, $path);
				if ($file === null) {
					$this->warn($userId, $photoId, $path, 'the file is not in Files');
					continue;
				}
				// Deleting a photo trashes its file: two photos must never share one.
				if ($this->photos->isFileOfAnotherPhoto($userId, $file->getId(), $photoId)) {
					$this->warn($userId, $photoId, $path, 'the file belongs to another photo');
					continue;
				}
				$this->photoService->attachFile($userId, $photoId, $file);
			} catch (\Throwable $e) {
				$this->warn($userId, $photoId, $path, $e->getMessage());
			}
		}
	}

	private function warn(string $userId, string $photoId, string $path, string $reason): void {
		$this->logger->warning('Imported photo {photoId} of {userId} has no file: {path}: {reason}', [
			'app' => 'tripbook',
			'photoId' => $photoId,
			'userId' => $userId,
			'path' => $path,
			'reason' => $reason,
		]);
	}
}
