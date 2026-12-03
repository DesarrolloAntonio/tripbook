<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\RowStamper;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\VersionClock;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IDBConnection;

/**
 * Adds photos of the user's Files to a trip: the files of a Photos album (the browser lists
 * them) or every image under a folder. The files are only referenced, never copied or changed.
 *
 * When and where each photo was taken is read before the transaction (filesystem work must
 * not hold database locks); then every new photo, every photo shown again and the trip get
 * one version in one transaction. A file the trip already has is left alone, so importing the
 * same album again only adds what is new.
 */
final class TripPhotoImporter {
	/** Files per import: what a client sends at once, and how far a folder is walked. */
	public const int MAX_FILES = 2000;

	public const string SOURCE_ALBUM = 'album';
	public const string SOURCE_FOLDER = 'folder';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly VersionClock $clock,
		private readonly RowStamper $stamper,
		private readonly TripRepository $trips,
		private readonly TripPhotoRepository $photos,
		private readonly IRootFolder $rootFolder,
		private readonly PhotoFacts $facts,
	) {
	}

	/**
	 * @param list<int> $fileIds
	 * @param ?string $album the Photos album the files come from, remembered as the trip's source
	 * @throws NotFound the trip is not a live trip of the user
	 * @throws ValidationFailed more than MAX_FILES files
	 */
	public function importFiles(string $userId, string $tripId, array $fileIds, ?string $album = null): ImportResult {
		if (count($fileIds) > self::MAX_FILES) {
			throw new ValidationFailed(['fileIds' => 'at most ' . self::MAX_FILES . ' files per import']);
		}
		$this->liveTrip($userId, $tripId);
		$userFolder = $this->rootFolder->getUserFolder($userId);
		$images = [];
		foreach (array_unique($fileIds) as $fileId) {
			$node = self::nodeById($userFolder, $fileId);
			if ($node instanceof File && self::isImage($node)) {
				$images[$node->getId()] = $node;
			}
		}
		$skipped = count(array_unique($fileIds)) - count($images);
		$source = $album === null ? null : ['kind' => self::SOURCE_ALBUM, 'ref' => $album];
		return $this->store($userId, $tripId, $images, $skipped, $source);
	}

	/**
	 * @throws NotFound the trip is not a live trip of the user, or the folder is not one of theirs
	 */
	public function importFolder(string $userId, string $tripId, int $folderId): ImportResult {
		$this->liveTrip($userId, $tripId);
		$folder = self::nodeById($this->rootFolder->getUserFolder($userId), $folderId);
		if (!$folder instanceof Folder) {
			throw new NotFound('Folder ' . $folderId . ' not found');
		}
		$images = [];
		$skipped = 0;
		self::collectImages($folder, $images, $skipped);
		return $this->store($userId, $tripId, $images, $skipped, ['kind' => self::SOURCE_FOLDER, 'ref' => (string)$folderId]);
	}

	/**
	 * @param array<int, File> $images file id => file
	 * @param array{kind: string, ref: string}|null $source
	 */
	private function store(string $userId, string $tripId, array $images, int $skipped, ?array $source): ImportResult {
		$known = $this->photos->findLiveByTripAndFiles($userId, $tripId, array_keys($images));
		$facts = [];
		foreach (array_diff_key($images, $known) as $fileId => $file) {
			$facts[$fileId] = $this->facts->of($file);
		}

		$this->connection->beginTransaction();
		try {
			// First, so that its row lock orders this write after any concurrent one of the user.
			$version = $this->clock->next($userId);
			$trip = $this->liveTrip($userId, $tripId);
			$known = $this->photos->findLiveByTripAndFiles($userId, $tripId, array_keys($images));
			$added = 0;
			$restored = 0;
			foreach (array_keys($images) as $fileId) {
				$photo = $known[$fileId] ?? null;
				if ($photo === null && isset($facts[$fileId])) {
					$this->insert($userId, $tripId, $fileId, $facts[$fileId], $version);
					$added++;
				} elseif ($photo !== null && $photo->hidden) {
					$photo->hidden = false;
					$this->stamper->stamp($photo, $version, ['hidden']);
					$this->photos->update($photo);
					$restored++;
				}
			}
			if ($added + $restored === 0) {
				// Nothing written: give the version back.
				$this->connection->rollBack();
				return new ImportResult(0, 0, $skipped);
			}
			$this->stampTrip($trip, $version, $source);
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			throw $e;
		}
		$this->connection->commit();
		return new ImportResult($added, $restored, $skipped);
	}

	/** @param array{takenAt: ?string, latitude: ?float, longitude: ?float} $facts */
	private function insert(string $userId, string $tripId, int $fileId, array $facts, int $version): void {
		$photo = new TripPhoto();
		$photo->id = Uuid::v7();
		$photo->userId = $userId;
		$photo->tripId = $tripId;
		$photo->fileId = $fileId;
		$photo->takenAt = $facts['takenAt'];
		$photo->latitude = $facts['latitude'];
		$photo->longitude = $facts['longitude'];
		$photo->hidden = false;
		$this->stamper->stamp($photo, $version, ['tripId', 'fileId', 'takenAt', 'latitude', 'longitude', 'hidden']);
		$this->photos->insert($photo);
	}

	/**
	 * Stamps the trip, which follows its photos; the first import sets where they came from.
	 *
	 * @param array{kind: string, ref: string}|null $source
	 */
	private function stampTrip(Trip $trip, int $version, ?array $source): void {
		$changed = [];
		if ($trip->source === null && $source !== null) {
			$trip->source = $source;
			$changed[] = 'source';
		}
		$this->stamper->stamp($trip, $version, $changed);
		$this->trips->update($trip);
	}

	/** @throws NotFound */
	private function liveTrip(string $userId, string $tripId): Trip {
		$trip = $this->trips->findOwned($userId, $tripId);
		if ($trip === null || $trip->deleted) {
			throw new NotFound('Trip ' . $tripId . ' not found');
		}
		return $trip;
	}

	/**
	 * Every image under the folder, depth first, leaving out folders hidden from Photos (those
	 * with a .nomedia file, like the app's own photo folder) and anything past MAX_FILES.
	 *
	 * @param array<int, File> $images file id => file
	 */
	private static function collectImages(Folder $folder, array &$images, int &$skipped): void {
		if ($folder->nodeExists(PhotoFiles::NOMEDIA)) {
			return;
		}
		foreach ($folder->getDirectoryListing() as $node) {
			if ($node instanceof Folder) {
				self::collectImages($node, $images, $skipped);
			} elseif ($node instanceof File && self::isImage($node)) {
				if (count($images) < self::MAX_FILES) {
					$images[$node->getId()] = $node;
				} else {
					$skipped++;
				}
			}
		}
	}

	private static function nodeById(Folder $userFolder, int $id): ?Node {
		try {
			$node = $userFolder->getFirstNodeById($id);
		} catch (NotFoundException|NotPermittedException) {
			return null;
		}
		return $node !== null && $node->isReadable() ? $node : null;
	}

	private static function isImage(File $file): bool {
		return str_starts_with($file->getMimetype(), 'image/');
	}
}
