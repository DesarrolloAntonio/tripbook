<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\UserMigration;

use OCA\Tripbook\BackgroundJob\LinkTripPhotoFiles;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Service\PhotoFiles;
use OCA\Tripbook\Service\TripPhotoImporter;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCP\BackgroundJob\IJobList;
use Psr\Log\LoggerInterface;

/**
 * Brings back the photos of imported trips once the user's Files are imported too (the files
 * migrator runs after Tripbook's): a trip photo references a file, so it can only exist once
 * the file does. A photo whose file is not at its exported path is left out (and logged), and
 * so is a trip's cover that was one of them.
 *
 * @psalm-type TripPhotoRecord = array{id: string, tripId: string, takenAt: ?string, latitude: ?float, longitude: ?float, hidden: bool, stopId: ?string, path: ?string, externalSource?: ?string, externalId?: ?string}
 */
final class TripPhotoFileLinker {
	/** Photos per job, so that the job's arguments stay small. */
	private const int PHOTOS_PER_JOB = 100;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IJobList $jobs,
		private readonly PhotoFiles $photoFiles,
		private readonly TripPhotoImporter $importer,
		private readonly TripRepository $trips,
		private readonly EntityWriter $writer,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * @param list<TripPhotoRecord> $photos
	 * @param array<string, string> $covers cover photo id by trip id
	 */
	public function queue(string $userId, array $photos, array $covers): void {
		foreach (array_chunk($photos, self::PHOTOS_PER_JOB) as $chunk) {
			$ids = array_flip(array_column($chunk, 'id'));
			$chunkCovers = array_filter($covers, static fn (string $photoId): bool => isset($ids[$photoId]));
			$this->jobs->add(LinkTripPhotoFiles::class, ['userId' => $userId, 'photos' => $chunk, 'covers' => $chunkCovers]);
		}
	}

	/**
	 * @param list<TripPhotoRecord> $photos
	 * @param array<string, string> $covers cover photo id by trip id
	 */
	public function link(string $userId, array $photos, array $covers): void {
		$found = [];
		foreach ($photos as $photo) {
			$externalSource = $photo['externalSource'] ?? null;
			$externalId = $photo['externalId'] ?? null;
			if ($photo['path'] === null) {
				if ($externalSource === null || $externalId === null) {
					continue;
				}
				$found[] = [
					'id' => $photo['id'],
					'tripId' => $photo['tripId'],
					'fileId' => null,
					'externalSource' => $externalSource,
					'externalId' => $externalId,
					'takenAt' => $photo['takenAt'],
					'latitude' => $photo['latitude'],
					'longitude' => $photo['longitude'],
					'hidden' => $photo['hidden'],
					'stopId' => $photo['stopId'],
				];
				continue;
			}
			$file = $this->photoFiles->findByPath($userId, $photo['path']);
			if ($file === null || !PhotoFiles::isImage($file)) {
				$this->logger->warning('Imported trip photo {photoId} of {userId} is left out: {path} is not an image in Files', [
					'app' => 'tripbook',
					'photoId' => $photo['id'],
					'userId' => $userId,
					'path' => $photo['path'],
				]);
				continue;
			}
			$found[] = [
				'id' => $photo['id'],
				'tripId' => $photo['tripId'],
				'fileId' => $file->getId(),
				'externalSource' => null,
				'externalId' => null,
				'takenAt' => $photo['takenAt'],
				'latitude' => $photo['latitude'],
				'longitude' => $photo['longitude'],
				'hidden' => $photo['hidden'],
				'stopId' => $photo['stopId'],
			];
		}
		$this->importer->restore($userId, $found);
		foreach ($covers as $tripId => $photoId) {
			$this->setCover($userId, $tripId, $photoId);
		}
	}

	private function setCover(string $userId, string $tripId, string $photoId): void {
		$trip = $this->trips->findOwned($userId, $tripId);
		if ($trip === null || $trip->deleted) {
			return;
		}
		$result = $this->writer->apply($userId, new Mutation(EntityType::Trip->value, $tripId, Mutation::UPSERT, $trip->version, ['coverPhotoId' => $photoId]));
		if ($result->status !== ApplyResult::APPLIED) {
			$this->logger->info('Imported trip {tripId} of {userId} has no cover: its photo was left out', ['app' => 'tripbook', 'tripId' => $tripId, 'userId' => $userId]);
		}
	}
}
