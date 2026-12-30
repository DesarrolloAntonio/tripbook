<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Trip;
use OCA\Tripbook\Db\TripPhoto;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Exception\ImmichForbidden;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Http\ImmichClient;
use OCA\Tripbook\Sync\RowStamper;
use OCA\Tripbook\Sync\Serializer;
use OCA\Tripbook\Sync\TripFollowsPhotos;
use OCA\Tripbook\Sync\VersionClock;
use OCP\Files\File;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Bidirectional synchronization between a Tripbook trip and a linked Immich album.
 *
 * - Reads the Immich album once per sync and pulls new images into Tripbook (`onlyNew: true`,
 *   keeping hidden and deleted photos out).
 * - Tracks `syncedAlbumKey` per photo so a photo previously confirmed in this album that the user
 *   later removed from Immich stays visible in the trip and is NOT re-added to the album.
 * - Uploads at most `MAX_UPLOADS_PER_REQUEST` local photos per call, persisting each uploaded
 *   `externalId` immediately so interrupted syncs resume without re-uploading, and returns
 *   `hasMore: true` when more local photos remain to push.
 * - If the user's Immich API key is read-only (HTTP 403), pulls still complete and `readOnly: true`
 *   is returned so the UI can warn the user clearly.
 */
final class TripImmichSync {
	/** Maximum local photos uploaded to Immich in a single HTTP request before returning `hasMore: true`. */
	public const int MAX_UPLOADS_PER_REQUEST = 20;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly VersionClock $clock,
		private readonly RowStamper $stamper,
		private readonly TripRepository $trips,
		private readonly TripPhotoRepository $photos,
		private readonly PhotoFiles $photoFiles,
		private readonly TripFollowsPhotos $tripFollowsPhotos,
		private readonly TripPhotoImporter $importer,
		private readonly ImmichClient $immich,
		private readonly ImmichCredentials $credentials,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * @return array{albumId: string, albumName: string, pulled: int, pushed: int, skipped: int, readOnly: bool, hasMore: bool, trip: array<string, mixed>}
	 * @throws NotFound unknown/deleted trip or unknown Immich album
	 * @throws ValidationFailed Immich not configured/connected, invalid input, or no Immich album linked
	 * @throws ImmichForbidden creating a brand-new Immich album failed because the API key is read-only
	 * @throws UpstreamFailed Immich unreachable
	 */
	public function sync(string $userId, string $tripId, ?string $albumId = null, ?string $createAlbumName = null): array {
		$trip = $this->liveTrip($userId, $tripId);
		if (!$this->immich->isConfigured()) {
			throw new ValidationFailed(['immich' => 'Immich is not configured on this server']);
		}
		$apiKey = $this->credentials->getKey($userId);
		if ($apiKey === null) {
			throw new ValidationFailed(['immich' => 'Connect your Immich API key in settings first']);
		}

		$trimmedCreate = $createAlbumName !== null ? trim($createAlbumName) : '';
		$trimmedAlbumId = $albumId !== null ? trim($albumId) : '';
		$createdNow = false;
		$albumAssets = [];

		if ($trimmedCreate !== '') {
			if (mb_strlen($trimmedCreate) > 255) {
				throw new ValidationFailed(['createAlbumName' => 'must be at most 255 characters']);
			}
			$created = $this->immich->createAlbum($apiKey, $trimmedCreate);
			$targetAlbumId = $created['id'];
			$albumName = $created['name'];
			$createdNow = true;
			$this->importer->setSource($userId, $tripId, ['kind' => TripPhotoImporter::SOURCE_IMMICH, 'ref' => $targetAlbumId]);
		} else {
			if ($trimmedAlbumId !== '') {
				$targetAlbumId = $trimmedAlbumId;
			} elseif ($trip->source !== null && $trip->source['kind'] === TripPhotoImporter::SOURCE_IMMICH) {
				$targetAlbumId = $trip->source['ref'];
			} else {
				throw new ValidationFailed(['albumId' => 'choose an Immich album or link one first']);
			}
			// Read the album once and reuse its assets for both pull and push.
			$album = $this->immich->getAlbum($apiKey, $targetAlbumId);
			if ($album === null) {
				throw new NotFound('Immich album ' . $targetAlbumId . ' not found');
			}
			$albumName = $album['name'];
			$albumAssets = $album['assets'];
			$this->importer->setSource($userId, $tripId, ['kind' => TripPhotoImporter::SOURCE_IMMICH, 'ref' => $targetAlbumId]);
		}

		$albumSyncKey = TripPhotoImporter::albumSyncKey(TripPhotoImporter::SOURCE_IMMICH, $targetAlbumId);

		// 1. Pre-match local photos without externalId (including hidden ones) against album
		//    checksums BEFORE importing, so photos already in the album are linked instead of
		//    duplicated (works even with > MAX_UPLOADS_PER_REQUEST photos or read-only keys).
		$pulled = 0;
		/** @var array<string, true> $existingAlbumAssets */
		$existingAlbumAssets = [];
		/** @var array<string, string> $localSha1ByPhotoId photoId => lowercase 40-char hex SHA-1 */
		$localSha1ByPhotoId = [];
		if (!$createdNow) {
			/** @var array<string, string> $assetIdBySha1 lowercase hex SHA-1 => immich asset id */
			$assetIdBySha1 = [];
			foreach ($albumAssets as $asset) {
				$existingAlbumAssets[$asset['id']] = true;
				$hex = self::checksumToHex($asset['checksum'] ?? null);
				if ($hex !== null && !isset($assetIdBySha1[$hex])) {
					$assetIdBySha1[$hex] = $asset['id'];
				}
			}

			if ($assetIdBySha1 !== []) {
				/** @var array<string, string> $matchedExternalByPhotoId photoId => immich asset id */
				$matchedExternalByPhotoId = [];
				foreach ($this->photos->findLiveByTrip($userId, $tripId) as $photo) {
					if ($photo->externalId !== null || $photo->fileId === null) {
						continue;
					}
					$file = $this->photoFiles->find($userId, $photo->fileId);
					if ($file === null || !PhotoFiles::isImage($file)) {
						continue;
					}
					$sha1 = self::sha1Hex($file);
					if ($sha1 === null) {
						continue;
					}
					$localSha1ByPhotoId[$photo->id] = $sha1;
					if (isset($assetIdBySha1[$sha1])) {
						$matchedExternalByPhotoId[$photo->id] = $assetIdBySha1[$sha1];
					}
				}
				if ($matchedExternalByPhotoId !== []) {
					$this->linkExternalIds($userId, $tripId, $matchedExternalByPhotoId, $albumSyncKey);
				}
			}

			$pullResult = $this->importer->importImmichAssets($userId, $tripId, $targetAlbumId, $albumAssets, true);
			$pulled = $pullResult->added + $pullResult->restored;
		}

		// 2. Push visible Tripbook photos that were never confirmed in this album yet.
		$pushed = 0;
		$skipped = 0;
		$readOnly = false;
		$hasMore = false;
		$uploadsAttempted = 0;
		/** @var array<string, string> $toAddByAssetId immichAssetId => photoId */
		$toAddByAssetId = [];
		/** @var list<string> $alreadyConfirmedPhotoIds */
		$alreadyConfirmedPhotoIds = [];

		foreach ($this->photos->findLiveByTrip($userId, $tripId) as $photo) {
			if ($photo->hidden) {
				continue;
			}
			// Already confirmed in this album before: if it is missing now, the user removed it
			// from Immich — keep it visible in the trip and do NOT re-add it to the album.
			if ($photo->syncedAlbumKey === $albumSyncKey) {
				continue;
			}
			if ($photo->externalSource === TripPhoto::EXTERNAL_IMMICH && $photo->externalId !== null) {
				if (isset($existingAlbumAssets[$photo->externalId])) {
					$alreadyConfirmedPhotoIds[] = $photo->id;
				} else {
					$toAddByAssetId[$photo->externalId] = $photo->id;
				}
				continue;
			}
			if ($photo->fileId === null) {
				continue;
			}
			if ($readOnly) {
				$skipped++;
				continue;
			}
			if ($uploadsAttempted >= self::MAX_UPLOADS_PER_REQUEST) {
				$hasMore = true;
				continue;
			}
			$file = $this->photoFiles->find($userId, $photo->fileId);
			if ($file === null || !PhotoFiles::isImage($file)) {
				$skipped++;
				continue;
			}
			$stream = $file->fopen('rb');
			if ($stream === false) {
				$skipped++;
				continue;
			}
			$uploadsAttempted++;
			try {
				if (isset($localSha1ByPhotoId[$photo->id])) {
					$sha1 = $localSha1ByPhotoId[$photo->id];
				} else {
					$ctx = hash_init('sha1');
					hash_update_stream($ctx, $stream);
					$sha1 = hash_final($ctx);
					rewind($stream);
				}

				$mtimeIso = gmdate('Y-m-d\TH:i:s\Z', max(0, $file->getMTime()));
				$createdIso = $photo->takenAt !== null ? $photo->takenAt . 'Z' : $mtimeIso;
				$uploaded = $this->immich->uploadAsset(
					$apiKey,
					$file->getName(),
					$file->getMimetype(),
					$stream,
					$createdIso,
					$mtimeIso,
					'tripbook-' . $photo->id,
					$sha1,
				);
				// Persist the external link immediately so interrupted batches never re-upload.
				$alreadyInAlbum = isset($existingAlbumAssets[$uploaded['id']]);
				$this->linkExternalId($userId, $tripId, $photo->id, $uploaded['id'], $alreadyInAlbum ? $albumSyncKey : null);
				if (!$alreadyInAlbum) {
					$toAddByAssetId[$uploaded['id']] = $photo->id;
				}
			} catch (ImmichForbidden) {
				$readOnly = true;
				$skipped++;
			} catch (\Throwable $e) {
				$this->logger->warning('Could not upload trip photo {photoId} to Immich: {message}', [
					'app' => 'tripbook',
					'photoId' => $photo->id,
					'message' => $e->getMessage(),
				]);
				$skipped++;
			} finally {
				/** @psalm-suppress RedundantCondition */
				if (is_resource($stream)) {
					fclose($stream);
				}
			}
		}

		if ($alreadyConfirmedPhotoIds !== []) {
			$this->photos->markSyncedAlbumKeyByIds($userId, $tripId, $alreadyConfirmedPhotoIds, $albumSyncKey);
		}

		if (!$readOnly && $toAddByAssetId !== []) {
			$requestedIds = array_keys($toAddByAssetId);
			try {
				$confirmedIds = $this->immich->addAssetsToAlbum($apiKey, $targetAlbumId, $requestedIds);
				$pushed = count($confirmedIds);
				$failedAdds = count($requestedIds) - $pushed;
				if ($failedAdds > 0) {
					$skipped += $failedAdds;
				}
				if ($confirmedIds !== []) {
					$this->photos->markSyncedAlbumKeyByExternalIds(
						$userId,
						$tripId,
						TripPhoto::EXTERNAL_IMMICH,
						$confirmedIds,
						$albumSyncKey,
					);
				}
			} catch (ImmichForbidden) {
				$readOnly = true;
			}
		}

		$updatedTrip = $this->liveTrip($userId, $tripId);
		return [
			'albumId' => $targetAlbumId,
			'albumName' => $albumName,
			'pulled' => $pulled,
			'pushed' => $pushed,
			'skipped' => $skipped,
			'readOnly' => $readOnly,
			'hasMore' => $hasMore && !$readOnly,
			'trip' => Serializer::toArray($updatedTrip),
		];
	}

	private function linkExternalId(string $userId, string $tripId, string $photoId, string $externalId, ?string $albumSyncKey): void {
		$this->linkExternalIds($userId, $tripId, [$photoId => $externalId], $albumSyncKey);
	}

	/**
	 * Links one or more live trip photos to Immich asset ids in a single transaction, optionally
	 * recording that they are already confirmed in `$albumSyncKey`. Hidden status is preserved.
	 *
	 * @param array<string, string> $externalIdsByPhotoId photoId => immichAssetId
	 */
	private function linkExternalIds(string $userId, string $tripId, array $externalIdsByPhotoId, ?string $albumSyncKey): void {
		if ($externalIdsByPhotoId === []) {
			return;
		}
		$this->connection->beginTransaction();
		try {
			$version = $this->clock->next($userId);
			$trip = $this->liveTrip($userId, $tripId);
			$photos = $this->photos->findOwnedByIds($userId, array_keys($externalIdsByPhotoId));
			$updated = 0;
			foreach ($externalIdsByPhotoId as $photoId => $externalId) {
				$photo = $photos[$photoId] ?? null;
				if ($photo === null || $photo->deleted || $photo->tripId !== $tripId) {
					continue;
				}
				$photo->externalSource = TripPhoto::EXTERNAL_IMMICH;
				$photo->externalId = $externalId;
				if ($albumSyncKey !== null) {
					$photo->syncedAlbumKey = $albumSyncKey;
				}
				$this->stamper->stamp($photo, $version, ['externalSource', 'externalId']);
				$this->photos->update($photo);
				$updated++;
			}
			if ($updated === 0) {
				$this->connection->rollBack();
				return;
			}
			$this->tripFollowsPhotos->stamp($trip, $version);
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			throw $e;
		}
		$this->connection->commit();
	}

	/**
	 * Converts an Immich SHA-1 checksum (base64-encoded 20-byte digest, or already 40-char hex)
	 * to lowercase hexadecimal matching `hash_final()` of a `sha1` context.
	 */
	private static function checksumToHex(?string $checksum): ?string {
		if ($checksum === null) {
			return null;
		}
		$trimmed = trim($checksum);
		if ($trimmed === '') {
			return null;
		}
		if (preg_match('/^[0-9a-fA-F]{40}\z/', $trimmed) === 1) {
			return strtolower($trimmed);
		}
		$decoded = base64_decode($trimmed, true);
		if (!is_string($decoded) || strlen($decoded) !== 20) {
			return null;
		}
		return bin2hex($decoded);
	}

	private static function sha1Hex(File $file): ?string {
		$stream = $file->fopen('rb');
		if ($stream === false) {
			return null;
		}
		try {
			$ctx = hash_init('sha1');
			hash_update_stream($ctx, $stream);
			return hash_final($ctx);
		} finally {
			/** @psalm-suppress RedundantCondition */
			if (is_resource($stream)) {
				fclose($stream);
			}
		}
	}

	/** @throws NotFound */
	private function liveTrip(string $userId, string $tripId): Trip {
		$trip = $this->trips->findOwned($userId, $tripId);
		if ($trip === null || $trip->deleted) {
			throw new NotFound('Trip ' . $tripId . ' not found');
		}
		return $trip;
	}
}
