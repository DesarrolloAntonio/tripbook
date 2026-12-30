<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Exception\FileLocked;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\QuotaExceeded;
use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Http\ImmichClient;
use OCA\Tripbook\Sync\RowStamper;
use OCA\Tripbook\Sync\Serializer;
use OCA\Tripbook\Sync\TripFollowsPhotos;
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
	public const string SOURCE_IMMICH = 'immich';

	public static function albumSyncKey(string $kind, string $ref): string {
		return $kind . ':' . $ref;
	}

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly VersionClock $clock,
		private readonly RowStamper $stamper,
		private readonly TripRepository $trips,
		private readonly TripPhotoRepository $photos,
		private readonly StopRepository $stops,
		private readonly IRootFolder $rootFolder,
		private readonly PhotoFacts $facts,
		private readonly TripFollowsPhotos $tripFollowsPhotos,
		private readonly TripStops $tripStops,
		private readonly StopNameQueue $stopNameQueue,
		private readonly ImmichClient $immich,
		private readonly ImmichCredentials $immichCredentials,
		private readonly PhotoFiles $photoFiles,
	) {
	}

	/**
	 * @param list<int> $fileIds
	 * @param ?string $album the Photos album the files come from, remembered as the trip's source
	 * @param bool $onlyNew when true, hidden photos already in the trip stay hidden instead of being restored
	 * @param ?string $stopId optional live stop of this trip to assign imported photos to directly
	 * @throws NotFound the trip is not a live trip of the user
	 * @throws ValidationFailed more than MAX_FILES files, or stopId is not a live stop of this trip
	 */
	public function importFiles(string $userId, string $tripId, array $fileIds, ?string $album = null, bool $onlyNew = false, ?string $stopId = null): ImportResult {
		if (count($fileIds) > self::MAX_FILES) {
			throw new ValidationFailed(['fileIds' => 'at most ' . self::MAX_FILES . ' files per import']);
		}
		$this->liveTrip($userId, $tripId);
		if ($stopId !== null && $this->stopIn($userId, $tripId, $stopId) === null) {
			throw new ValidationFailed(['stopId' => 'must be a live stop of this trip']);
		}
		$userFolder = $this->rootFolder->getUserFolder($userId);
		$images = [];
		foreach (array_unique($fileIds) as $fileId) {
			$node = self::nodeById($userFolder, $fileId);
			if ($node instanceof File && PhotoFiles::isImage($node)) {
				$images[$node->getId()] = $node;
			}
		}
		$skipped = count(array_unique($fileIds)) - count($images);
		$source = $album === null ? null : ['kind' => self::SOURCE_ALBUM, 'ref' => $album];
		return $this->store($userId, $tripId, $images, $skipped, $source, $onlyNew, $stopId);
	}

	/**
	 * Stores a raw image file under `<photo_folder>/trips/<tripId>/` idempotently and adds it to
	 * the trip (optionally assigned straight to `$stopId`).
	 *
	 * @param resource $stream rewound image bytes (already verified via PhotoFiles::typeOf)
	 * @return array<string, mixed> serialized TripPhoto row
	 * @throws NotFound unknown/deleted trip
	 * @throws ValidationFailed invalid stopId or file could not be imported
	 * @throws QuotaExceeded|FileLocked|\OCP\Files\NotPermittedException|\OCP\Files\GenericFileException
	 */
	public function uploadPhoto(string $userId, string $tripId, string $fileName, string $mime, $stream, string $sha256, ?string $stopId = null): array {
		$trip = $this->liveTrip($userId, $tripId);
		if ($stopId !== null && $this->stopIn($userId, $tripId, $stopId) === null) {
			throw new ValidationFailed(['stopId' => 'must be a live stop of this trip']);
		}
		$safeName = self::ensureImageExtension($fileName, $mime);
		$linkedFolder = $this->writableLinkedFolder($userId, $trip);
		$file = $linkedFolder !== null
			? $this->photoFiles->storeTripPhotoInFolder($linkedFolder, $safeName, $stream, $sha256)
			: $this->photoFiles->storeTripPhoto($userId, $tripId, $safeName, $stream, $sha256);
		$this->importFiles($userId, $tripId, [$file->getId()], null, false, $stopId);
		$known = $this->photos->findLiveByTripAndFiles($userId, $tripId, [$file->getId()]);
		$photo = $known[$file->getId()] ?? null;
		if ($photo === null) {
			throw new ValidationFailed(['body' => 'could not register uploaded image']);
		}
		return Serializer::toArray($photo);
	}

	/**
	 * Lists all visible local Nextcloud Files photos of a trip with their relative Files path
	 * (used by WebDAV clients to add them to a Nextcloud Photos album without copying).
	 *
	 * @return list<array{photoId: string, fileId: int, path: string, synced: bool}>
	 * @throws NotFound unknown/deleted trip
	 */
	public function listPhotoFiles(string $userId, string $tripId): array {
		$trip = $this->liveTrip($userId, $tripId);
		$linkedAlbumKey = ($trip->source !== null && $trip->source['kind'] === self::SOURCE_ALBUM)
			? self::albumSyncKey(self::SOURCE_ALBUM, $trip->source['ref'])
			: null;
		$userFolder = $this->rootFolder->getUserFolder($userId);
		$items = [];
		foreach ($this->photos->findLiveByTrip($userId, $tripId) as $photo) {
			if ($photo->hidden || $photo->fileId === null) {
				continue;
			}
			$node = self::nodeById($userFolder, $photo->fileId);
			if (!$node instanceof File) {
				continue;
			}
			$rel = $userFolder->getRelativePath($node->getPath());
			if ($rel === null) {
				continue;
			}
			$trimmed = ltrim($rel, '/');
			if ($trimmed === '') {
				continue;
			}
			$items[] = [
				'photoId' => $photo->id,
				'fileId' => $photo->fileId,
				'path' => $trimmed,
				'synced' => $linkedAlbumKey !== null && $photo->syncedAlbumKey === $linkedAlbumKey,
			];
		}
		return $items;
	}

	/**
	 * Records that the given local trip photos were confirmed present in the linked Nextcloud Photos
	 * album so that if the user later removes one from that album, Tripbook keeps it in the trip
	 * without re-adding it to the album.
	 *
	 * @param list<int> $fileIds
	 * @throws NotFound unknown/deleted trip
	 * @throws ValidationFailed invalid album name or too many file ids
	 */
	public function markPhotosSyncedToAlbum(string $userId, string $tripId, string $album, array $fileIds): int {
		$trimmedAlbum = trim($album);
		if ($trimmedAlbum === '' || mb_strlen($trimmedAlbum) > 255) {
			throw new ValidationFailed(['album' => 'must be between 1 and 255 characters']);
		}
		if (count($fileIds) > self::MAX_FILES) {
			throw new ValidationFailed(['fileIds' => 'at most ' . self::MAX_FILES . ' files per request']);
		}
		$trip = $this->liveTrip($userId, $tripId);
		if ($fileIds === [] || $trip->source === null || $trip->source['kind'] !== self::SOURCE_ALBUM || $trip->source['ref'] !== $trimmedAlbum) {
			return 0;
		}
		return $this->photos->markSyncedAlbumKeyByFileIds(
			$userId,
			$tripId,
			$fileIds,
			self::albumSyncKey(self::SOURCE_ALBUM, $trimmedAlbum),
		);
	}

	/**
	 * Sets, changes, or clears the linked album/folder source of a trip.
	 *
	 * @param array{kind: string, ref: string}|null $source
	 * @return array<string, mixed> serialized Trip row
	 * @throws NotFound unknown/deleted trip or unknown folder
	 * @throws ValidationFailed invalid kind or ref
	 */
	public function setSource(string $userId, string $tripId, ?array $source): array {
		$normalized = null;
		if ($source !== null) {
			$kind = $source['kind'];
			$ref = trim($source['ref']);
			if (!in_array($kind, [self::SOURCE_ALBUM, self::SOURCE_FOLDER, self::SOURCE_IMMICH], true)) {
				throw new ValidationFailed(['kind' => 'must be album, folder or immich']);
			}
			if ($ref === '' || mb_strlen($ref) > 255) {
				throw new ValidationFailed(['ref' => 'must be between 1 and 255 characters']);
			}
			if ($kind === self::SOURCE_FOLDER) {
				if (!ctype_digit($ref) || (int)$ref <= 0) {
					throw new ValidationFailed(['ref' => 'must be a positive folder file id']);
				}
				$node = self::nodeById($this->rootFolder->getUserFolder($userId), (int)$ref);
				if (!$node instanceof Folder) {
					throw new NotFound('Folder ' . $ref . ' not found');
				}
			}
			$normalized = ['kind' => $kind, 'ref' => $ref];
		}

		$this->connection->beginTransaction();
		try {
			// Acquire the user version lock before reading the Trip row so a concurrent edit
			// committed in the meantime is never overwritten by the full-row ORM update.
			$version = $this->clock->next($userId);
			$trip = $this->liveTrip($userId, $tripId);
			$sameSource = $trip->source === null
				? $normalized === null
				: ($normalized !== null && ($trip->source['kind'] ?? null) === $normalized['kind'] && ($trip->source['ref'] ?? null) === $normalized['ref']);
			if ($sameSource) {
				$this->connection->rollBack();
				return Serializer::toArray($trip);
			}
			$trip->source = $normalized;
			$this->stamper->stamp($trip, $version, ['source']);
			$this->trips->update($trip);
			$this->photos->clearSyncedAlbumKeyByTrip($userId, $tripId);
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			throw $e;
		}
		$this->connection->commit();
		return Serializer::toArray($trip);
	}

	/**
	 * Links (or reuses) a Nextcloud Files folder, moves any Tripbook-uploaded photos of this trip
	 * into it (keeping their fileIds intact), and imports new images from the folder.
	 *
	 * @return array{folderId: int, folderPath: string, pulled: int, moved: int, trip: array<string, mixed>}
	 * @throws NotFound unknown/deleted trip or folder
	 * @throws ValidationFailed invalid folder path or no folder linked
	 * @throws QuotaExceeded|NotPermittedException
	 */
	public function syncFolder(string $userId, string $tripId, ?int $folderId = null, ?string $createFolderPath = null): array {
		$trip = $this->liveTrip($userId, $tripId);
		$userFolder = $this->rootFolder->getUserFolder($userId);

		if ($createFolderPath !== null && trim($createFolderPath) !== '') {
			$cleanPath = self::validateRelativeFolderPath($createFolderPath);
			$folder = $this->photoFiles->ensureUserFolder($userId, $cleanPath);
		} else {
			$targetId = $folderId;
			if ($targetId === null && $trip->source !== null && $trip->source['kind'] === self::SOURCE_FOLDER && ctype_digit($trip->source['ref'])) {
				$targetId = (int)$trip->source['ref'];
			}
			if ($targetId === null || $targetId <= 0) {
				throw new ValidationFailed(['folderId' => 'choose a folder or link one first']);
			}
			$node = self::nodeById($userFolder, $targetId);
			if (!$node instanceof Folder) {
				throw new NotFound('Folder ' . $targetId . ' not found');
			}
			$folder = $node;
		}

		$this->setSource($userId, $tripId, ['kind' => self::SOURCE_FOLDER, 'ref' => (string)$folder->getId()]);
		$moved = $this->photoFiles->moveTripUploadsToFolder($userId, $tripId, $folder);
		$result = $this->importFolder($userId, $tripId, $folder->getId(), true);
		$updatedTrip = $this->liveTrip($userId, $tripId);
		$rel = ltrim((string)$userFolder->getRelativePath($folder->getPath()), '/');
		return [
			'folderId' => $folder->getId(),
			'folderPath' => $rel === '' ? '/' : '/' . $rel,
			'pulled' => $result->added + $result->restored,
			'moved' => $moved,
			'trip' => Serializer::toArray($updatedTrip),
		];
	}

	private function writableLinkedFolder(string $userId, Trip $trip): ?Folder {
		if ($trip->source === null || $trip->source['kind'] !== self::SOURCE_FOLDER || !ctype_digit($trip->source['ref'])) {
			return null;
		}
		$node = self::nodeById($this->rootFolder->getUserFolder($userId), (int)$trip->source['ref']);
		return $node instanceof Folder && $node->isCreatable() ? $node : null;
	}

	private static function validateRelativeFolderPath(string $raw): string {
		$trimmed = trim($raw, " \t\n\r\0\x0B/");
		if ($trimmed === '' || mb_strlen($trimmed) > 255) {
			throw new ValidationFailed(['createFolderPath' => 'must be a relative folder path of 1-255 characters']);
		}
		foreach (explode('/', $trimmed) as $segment) {
			if ($segment === '' || $segment === '.' || $segment === '..') {
				throw new ValidationFailed(['createFolderPath' => 'must not contain empty, "." or ".." segments']);
			}
		}
		return $trimmed;
	}

	private static function ensureImageExtension(string $rawName, string $mime): string {
		$clean = PhotoFiles::sanitizeAttachmentName($rawName);
		$ext = PhotoFiles::EXTENSIONS[$mime] ?? 'jpg';
		$dot = strrpos($clean, '.');
		if ($dot !== false && $dot > 0) {
			$existingExt = strtolower(substr($clean, $dot + 1));
			if (in_array($existingExt, ['jpg', 'jpeg', 'png', 'webp', 'heic'], true)) {
				return $clean;
			}
		}
		return $clean . '.' . $ext;
	}

	/**
	 * @param bool $onlyNew when true, hidden photos already in the trip stay hidden instead of being restored
	 * @throws NotFound the trip is not a live trip of the user, or the folder is not one of theirs
	 * @throws ValidationFailed the folder holds more than MAX_FILES images
	 */
	public function importFolder(string $userId, string $tripId, int $folderId, bool $onlyNew = false): ImportResult {
		$this->liveTrip($userId, $tripId);
		$folder = self::nodeById($this->rootFolder->getUserFolder($userId), $folderId);
		if (!$folder instanceof Folder) {
			throw new NotFound('Folder ' . $folderId . ' not found');
		}
		$images = [];
		self::collectImages($folder, $images);
		return $this->store($userId, $tripId, $images, 0, ['kind' => self::SOURCE_FOLDER, 'ref' => (string)$folderId], $onlyNew);
	}

	/**
	 * Imports image references from an Immich album without copying files into Nextcloud Files.
	 *
	 * @throws NotFound unknown trip or unknown Immich album
	 * @throws ValidationFailed Immich is not configured/connected or the album holds too many images
	 * @throws UpstreamFailed Immich did not answer while reading album assets
	 */
	public function importImmichAlbum(string $userId, string $tripId, string $albumId, bool $onlyNew = false): ImportResult {
		$this->liveTrip($userId, $tripId);
		$apiKey = $this->requireImmichKey($userId);
		$album = $this->immich->getAlbum($apiKey, $albumId);
		if ($album === null) {
			throw new NotFound('Immich album ' . $albumId . ' not found');
		}
		return $this->importImmichAssets($userId, $tripId, $albumId, $album['assets'], $onlyNew);
	}

	/**
	 * Imports pre-fetched image references of an Immich album without reading the album again.
	 *
	 * @param list<array{id: string, takenAt: ?string, latitude: ?float, longitude: ?float, checksum?: ?string}> $assets
	 * @throws NotFound unknown trip
	 * @throws ValidationFailed the album holds more than MAX_FILES images
	 */
	public function importImmichAssets(string $userId, string $tripId, string $albumId, array $assets, bool $onlyNew = false): ImportResult {
		$this->liveTrip($userId, $tripId);
		if (count($assets) > self::MAX_FILES) {
			throw new ValidationFailed(['immichAlbumId' => 'at most ' . self::MAX_FILES . ' images per import']);
		}
		return $this->storeExternal($userId, $tripId, TripPhoto::EXTERNAL_IMMICH, $assets, ['kind' => self::SOURCE_IMMICH, 'ref' => $albumId], $onlyNew);
	}

	/**
	 * Imports image references from Immich taken within the inclusive calendar date range.
	 *
	 * @throws NotFound unknown trip
	 * @throws ValidationFailed invalid date range or Immich is not configured/connected
	 * @throws UpstreamFailed Immich did not answer
	 */
	public function importImmichDateRange(string $userId, string $tripId, string $fromDate, string $toDate, bool $onlyNew = false): ImportResult {
		$this->liveTrip($userId, $tripId);
		if (!self::isIsoDate($fromDate) || !self::isIsoDate($toDate) || $fromDate > $toDate) {
			throw new ValidationFailed(['immichFrom' => 'must be a valid YYYY-MM-DD range with immichFrom <= immichTo']);
		}
		$apiKey = $this->requireImmichKey($userId);
		$assets = $this->immich->searchAssetsByDate($apiKey, $fromDate, $toDate);
		if ($assets === null) {
			throw new UpstreamFailed('Could not search Immich assets');
		}
		return $this->storeExternal($userId, $tripId, TripPhoto::EXTERNAL_IMMICH, $assets, null, $onlyNew);
	}

	/**
	 * @param list<array{id: string, takenAt: ?string, latitude: ?float, longitude: ?float, checksum?: ?string}> $assets
	 * @param array{kind: string, ref: string}|null $source
	 */
	private function storeExternal(string $userId, string $tripId, string $externalSource, array $assets, ?array $source, bool $onlyNew): ImportResult {
		/** @var array<string, array{takenAt: ?string, latitude: ?float, longitude: ?float}> $byId */
		$byId = [];
		foreach ($assets as $asset) {
			$byId[$asset['id']] = [
				'takenAt' => $asset['takenAt'],
				'latitude' => $asset['latitude'],
				'longitude' => $asset['longitude'],
			];
		}
		$albumSyncKey = ($source !== null && $source['kind'] === self::SOURCE_IMMICH)
			? self::albumSyncKey(self::SOURCE_IMMICH, $source['ref'])
			: null;

		$this->connection->beginTransaction();
		try {
			$version = $this->clock->next($userId);
			$trip = $this->liveTrip($userId, $tripId);
			$externalIds = array_keys($byId);
			$known = $this->photos->findLiveByTripAndExternal($userId, $tripId, $externalSource, $externalIds);
			$deletedIds = $onlyNew ? $this->photos->findDeletedExternalIdsByTrip($userId, $tripId, $externalSource, $externalIds) : [];
			$added = 0;
			$restored = 0;
			foreach ($byId as $externalId => $facts) {
				$photo = $known[$externalId] ?? null;
				if ($photo === null) {
					if (isset($deletedIds[$externalId])) {
						continue;
					}
					$this->insert(self::row(Uuid::v7(), $userId, $tripId, null, $facts, false, null, $externalSource, $externalId, $albumSyncKey), $version);
					$added++;
				} elseif (!$onlyNew && $photo->hidden) {
					$photo->hidden = false;
					if ($albumSyncKey !== null) {
						$photo->syncedAlbumKey = $albumSyncKey;
					}
					$this->stamper->stamp($photo, $version, ['hidden']);
					$this->photos->update($photo);
					$restored++;
				}
			}
			if ($added + $restored === 0) {
				$this->connection->rollBack();
				if ($albumSyncKey !== null && $externalIds !== []) {
					$this->photos->markSyncedAlbumKeyByExternalIds($userId, $tripId, $externalSource, $externalIds, $albumSyncKey);
				}
				return new ImportResult(0, 0, 0);
			}
			$stops = $this->tripStops->groupWithin($userId, $tripId, $version);
			$this->tripFollowsPhotos->stamp($trip, $version, source: $source);
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			throw $e;
		}
		$this->connection->commit();
		if ($albumSyncKey !== null && $externalIds !== []) {
			$this->photos->markSyncedAlbumKeyByExternalIds($userId, $tripId, $externalSource, $externalIds, $albumSyncKey);
		}
		if ($stops->newStops !== []) {
			$this->stopNameQueue->enqueue($userId, $tripId);
		}
		return new ImportResult($added, $restored, 0);
	}

	/**
	 * @param array<int, File> $images file id => file
	 * @param array{kind: string, ref: string}|null $source
	 */
	private function store(string $userId, string $tripId, array $images, int $skipped, ?array $source, bool $onlyNew, ?string $stopId = null): ImportResult {
		$fileIds = array_keys($images);
		$known = $this->photos->findLiveByTripAndFiles($userId, $tripId, $fileIds);
		$deletedIds = $onlyNew ? $this->photos->findDeletedFileIdsByTrip($userId, $tripId, $fileIds) : [];
		$facts = [];
		foreach (array_diff_key($images, $known) as $fileId => $file) {
			if (isset($deletedIds[$fileId])) {
				continue;
			}
			$facts[$fileId] = $this->facts->of($file);
		}
		$albumSyncKey = ($source !== null && $source['kind'] === self::SOURCE_ALBUM)
			? self::albumSyncKey(self::SOURCE_ALBUM, $source['ref'])
			: null;

		$this->connection->beginTransaction();
		try {
			// First, so that its row lock orders this write after any concurrent one of the user.
			$version = $this->clock->next($userId);
			$trip = $this->liveTrip($userId, $tripId);
			if ($stopId !== null && $this->stopIn($userId, $tripId, $stopId) === null) {
				throw new ValidationFailed(['stopId' => 'must be a live stop of this trip']);
			}
			$known = $this->photos->findLiveByTripAndFiles($userId, $tripId, $fileIds);
			$deletedIds = $onlyNew ? $this->photos->findDeletedFileIdsByTrip($userId, $tripId, $fileIds) : [];
			$added = 0;
			$restored = 0;
			foreach ($fileIds as $fileId) {
				$photo = $known[$fileId] ?? null;
				if ($photo === null && isset($facts[$fileId]) && !isset($deletedIds[$fileId])) {
					$this->insert(self::row(Uuid::v7(), $userId, $tripId, $fileId, $facts[$fileId], false, $stopId, null, null, $albumSyncKey), $version);
					$added++;
				} elseif ($photo !== null) {
					$changedFields = [];
					if (!$onlyNew && $photo->hidden) {
						$photo->hidden = false;
						$changedFields[] = 'hidden';
					}
					if ($stopId !== null && $photo->stopId !== $stopId) {
						$photo->stopId = $stopId;
						$changedFields[] = 'stopId';
					}
					if ($changedFields !== []) {
						if ($albumSyncKey !== null) {
							$photo->syncedAlbumKey = $albumSyncKey;
						}
						$this->stamper->stamp($photo, $version, $changedFields);
						$this->photos->update($photo);
						$restored++;
					}
				}
			}
			if ($added + $restored === 0) {
				// Nothing written: give the version back.
				$this->connection->rollBack();
				if ($albumSyncKey !== null && $fileIds !== []) {
					$this->photos->markSyncedAlbumKeyByFileIds($userId, $tripId, $fileIds, $albumSyncKey);
				}
				return new ImportResult(0, 0, $skipped);
			}
			$newStops = [];
			if ($stopId === null) {
				$newStops = $this->tripStops->groupWithin($userId, $tripId, $version)->newStops;
			}
			$this->tripFollowsPhotos->stamp($trip, $version, source: $source);
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			throw $e;
		}
		$this->connection->commit();
		if ($albumSyncKey !== null && $fileIds !== []) {
			$this->photos->markSyncedAlbumKeyByFileIds($userId, $tripId, $fileIds, $albumSyncKey);
		}
		if ($newStops !== []) {
			$this->stopNameQueue->enqueue($userId, $tripId);
		}
		return new ImportResult($added, $restored, $skipped);
	}

	/**
	 * Re-reads EXIF capture dates and coordinates from Files for every live photo of the trip,
	 * updating only photos whose metadata actually changed (e.g. stripping fake upload dates or
	 * picking up newly edited EXIF tags). Stops, notes, cover photo and place links are preserved.
	 *
	 * @return array{updated: int, unchanged: int, missing: int}
	 * @throws NotFound the trip is not a live trip of the user
	 */
	public function refresh(string $userId, string $tripId): array {
		$tripSnapshot = $this->liveTrip($userId, $tripId);
		$existing = $this->photos->findLiveByTrip($userId, $tripId);
		if ($existing === []) {
			return ['updated' => 0, 'unchanged' => 0, 'missing' => 0];
		}
		$userFolder = null;
		$immichApiKey = $this->immich->isConfigured() ? $this->immichCredentials->getKey($userId) : null;
		/** @var array<string, array{takenAt: ?string, latitude: ?float, longitude: ?float}> $immichAlbumFacts */
		$immichAlbumFacts = [];
		if ($immichApiKey !== null && $tripSnapshot->source !== null && $tripSnapshot->source['kind'] === self::SOURCE_IMMICH) {
			try {
				$album = $this->immich->getAlbum($immichApiKey, $tripSnapshot->source['ref']);
			} catch (UpstreamFailed) {
				$album = null;
			}
			if ($album !== null) {
				foreach ($album['assets'] as $asset) {
					$immichAlbumFacts[$asset['id']] = [
						'takenAt' => $asset['takenAt'],
						'latitude' => $asset['latitude'],
						'longitude' => $asset['longitude'],
					];
				}
			}
		}

		/** @var array<string, array{takenAt: ?string, latitude: ?float, longitude: ?float}> $factsByPhoto */
		$factsByPhoto = [];
		$missing = 0;
		foreach ($existing as $photo) {
			if ($photo->externalSource === TripPhoto::EXTERNAL_IMMICH && $photo->externalId !== null) {
				if (isset($immichAlbumFacts[$photo->externalId])) {
					$factsByPhoto[$photo->id] = $immichAlbumFacts[$photo->externalId];
				} elseif ($immichApiKey !== null) {
					$fresh = $this->immich->getAssetFacts($immichApiKey, $photo->externalId);
					if ($fresh !== null) {
						$factsByPhoto[$photo->id] = $fresh;
					} else {
						$missing++;
					}
				} else {
					$missing++;
				}
				continue;
			}
			$userFolder ??= $this->rootFolder->getUserFolder($userId);
			$node = $photo->fileId === null ? null : self::nodeById($userFolder, $photo->fileId);
			if ($node instanceof File && PhotoFiles::isImage($node)) {
				$factsByPhoto[$photo->id] = $this->facts->of($node);
			} else {
				$missing++;
			}
		}
		if ($factsByPhoto === []) {
			return ['updated' => 0, 'unchanged' => 0, 'missing' => $missing];
		}

		$this->connection->beginTransaction();
		try {
			$version = $this->clock->next($userId);
			$trip = $this->liveTrip($userId, $tripId);
			$updated = 0;
			$unchanged = 0;
			foreach ($this->photos->findLiveByTrip($userId, $tripId) as $photo) {
				if (!isset($factsByPhoto[$photo->id])) {
					continue;
				}
				$fresh = $factsByPhoto[$photo->id];
				$changedFields = self::changedFactFields($photo, $fresh);
				if ($changedFields === []) {
					$unchanged++;
					continue;
				}
				$photo->takenAt = $fresh['takenAt'];
				$photo->latitude = $fresh['latitude'];
				$photo->longitude = $fresh['longitude'];
				$this->stamper->stamp($photo, $version, $changedFields);
				$this->photos->update($photo);
				$updated++;
			}
			if ($updated === 0) {
				$this->connection->rollBack();
				return ['updated' => 0, 'unchanged' => $unchanged, 'missing' => $missing];
			}
			$this->tripFollowsPhotos->stamp($trip, $version);
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			throw $e;
		}
		$this->connection->commit();
		return ['updated' => $updated, 'unchanged' => $unchanged, 'missing' => $missing];
	}

	/**
	 * @param array{takenAt: ?string, latitude: ?float, longitude: ?float} $fresh
	 * @return list<string>
	 */
	private static function changedFactFields(TripPhoto $photo, array $fresh): array {
		$changed = [];
		if ($photo->takenAt !== $fresh['takenAt']) {
			$changed[] = 'takenAt';
		}
		if (!self::sameCoord($photo->latitude, $fresh['latitude'])) {
			$changed[] = 'latitude';
		}
		if (!self::sameCoord($photo->longitude, $fresh['longitude'])) {
			$changed[] = 'longitude';
		}
		return $changed;
	}

	private static function sameCoord(?float $a, ?float $b): bool {
		if ($a === null || $b === null) {
			return $a === $b;
		}
		return abs($a - $b) < 1e-7;
	}

	/**
	 * Recreates trip photos of a user export with their ids and what was read when they were
	 * first imported, once their files are in this server's Files. Photos of trips that are not
	 * live trips of the user, and ids that already exist, are left out; a stop that is not a
	 * live stop of the photo's trip is forgotten. One version for all.
	 *
	 * @param list<array{id: string, tripId: string, fileId: ?int, externalSource?: ?string, externalId?: ?string, takenAt: ?string, latitude: ?float, longitude: ?float, hidden: bool, stopId: ?string}> $photos
	 */
	public function restore(string $userId, array $photos): void {
		$this->connection->beginTransaction();
		try {
			$version = $this->clock->next($userId);
			/** @var array<string, ?Trip> $trips by id, null when not a live trip of the user */
			$trips = [];
			/** @var array<string, Trip> $changed */
			$changed = [];
			foreach ($photos as $photo) {
				$tripId = $photo['tripId'];
				if (!array_key_exists($tripId, $trips)) {
					$trip = $this->trips->findOwned($userId, $tripId);
					$trips[$tripId] = $trip !== null && !$trip->deleted ? $trip : null;
				}
				$trip = $trips[$tripId];
				if ($trip === null || $this->photos->idExists($photo['id'])) {
					continue;
				}
				$facts = ['takenAt' => $photo['takenAt'], 'latitude' => $photo['latitude'], 'longitude' => $photo['longitude']];
				$stopId = $this->stopIn($userId, $tripId, $photo['stopId']);
				$this->insert(self::row($photo['id'], $userId, $tripId, $photo['fileId'], $facts, $photo['hidden'], $stopId, $photo['externalSource'] ?? null, $photo['externalId'] ?? null), $version);
				$changed[$tripId] = $trip;
			}
			foreach ($changed as $trip) {
				$this->tripFollowsPhotos->stamp($trip, $version);
			}
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			throw $e;
		}
		if ($changed === []) {
			// Nothing written: give the version back.
			$this->connection->rollBack();
		} else {
			$this->connection->commit();
		}
	}

	/** @param array{takenAt: ?string, latitude: ?float, longitude: ?float} $facts */
	private static function row(string $id, string $userId, string $tripId, ?int $fileId, array $facts, bool $hidden, ?string $stopId = null, ?string $externalSource = null, ?string $externalId = null, ?string $syncedAlbumKey = null): TripPhoto {
		$photo = new TripPhoto();
		$photo->id = $id;
		$photo->userId = $userId;
		$photo->tripId = $tripId;
		$photo->fileId = $fileId;
		$photo->externalSource = $externalSource;
		$photo->externalId = $externalId;
		$photo->takenAt = $facts['takenAt'];
		$photo->latitude = $facts['latitude'];
		$photo->longitude = $facts['longitude'];
		$photo->hidden = $hidden;
		$photo->stopId = $stopId;
		$photo->syncedAlbumKey = $syncedAlbumKey;
		return $photo;
	}

	private function insert(TripPhoto $photo, int $version): void {
		$this->stamper->stamp($photo, $version, ['tripId', 'fileId', 'externalSource', 'externalId', 'takenAt', 'latitude', 'longitude', 'hidden', 'stopId']);
		$this->photos->insert($photo);
	}

	/** @throws ValidationFailed */
	private function requireImmichKey(string $userId): string {
		if (!$this->immich->isConfigured()) {
			throw new ValidationFailed(['immich' => 'Immich is not configured on this server']);
		}
		$apiKey = $this->immichCredentials->getKey($userId);
		if ($apiKey === null) {
			throw new ValidationFailed(['immich' => 'Connect your Immich API key in settings first']);
		}
		return $apiKey;
	}

	private static function isIsoDate(string $value): bool {
		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
		return $date !== false && $date->format('Y-m-d') === $value;
	}

	/** @return ?string the stop when it is a live stop of the trip */
	private function stopIn(string $userId, string $tripId, ?string $stopId): ?string {
		$stop = $stopId === null ? null : $this->stops->findOwned($userId, $stopId);
		return $stop !== null && !$stop->deleted && $stop->tripId === $tripId ? $stopId : null;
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
	 * with a .nomedia file, like the app's own photo folder).
	 *
	 * @param array<int, File> $images file id => file
	 * @throws ValidationFailed the folder holds more than MAX_FILES images
	 */
	private static function collectImages(Folder $folder, array &$images): void {
		if ($folder->nodeExists(PhotoFiles::NOMEDIA)) {
			return;
		}
		foreach ($folder->getDirectoryListing() as $node) {
			if ($node instanceof Folder) {
				self::collectImages($node, $images);
			} elseif ($node instanceof File && PhotoFiles::isImage($node)) {
				$images[$node->getId()] = $node;
				if (count($images) > self::MAX_FILES) {
					throw new ValidationFailed(['folderId' => 'at most ' . self::MAX_FILES . ' images per import']);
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
}
