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
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Bidirectional synchronization between a Tripbook trip and a linked Immich album.
 *
 * - Pulls new images from the Immich album into Tripbook (`onlyNew: true`, keeping hidden photos hidden).
 * - Pushes visible Tripbook photos missing from the album: local Nextcloud Files photos are uploaded
 *   with SHA-1 checksum deduplication and linked (`externalSource='immich'`, `externalId`) on the same
 *   TripPhoto row so future syncs never duplicate them.
 * - If the user's Immich API key is read-only (HTTP 403), pulls still complete and `readOnly: true`
 *   is returned so the UI can warn the user clearly.
 */
final class TripImmichSync {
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
	 * @return array{albumId: string, albumName: string, pulled: int, pushed: int, skipped: int, readOnly: bool, trip: array<string, mixed>}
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
			$album = $this->immich->getAlbum($apiKey, $targetAlbumId);
			if ($album === null) {
				throw new NotFound('Immich album ' . $targetAlbumId . ' not found');
			}
			$albumName = $album['name'];
			$this->importer->setSource($userId, $tripId, ['kind' => TripPhotoImporter::SOURCE_IMMICH, 'ref' => $targetAlbumId]);
		}

		// 1. Pull new photos from the Immich album into Tripbook.
		$pulled = 0;
		$existingAlbumAssets = [];
		if (!$createdNow) {
			$albumBeforePush = $this->immich->getAlbum($apiKey, $targetAlbumId);
			if ($albumBeforePush === null) {
				throw new UpstreamFailed('Could not read Immich album');
			}
			$albumName = $albumBeforePush['name'];
			foreach ($albumBeforePush['assets'] as $asset) {
				$existingAlbumAssets[$asset['id']] = true;
			}
			$pullResult = $this->importer->importImmichAlbum($userId, $tripId, $targetAlbumId, true);
			$pulled = $pullResult->added + $pullResult->restored;
		}

		// 2. Push visible Tripbook photos missing from the Immich album.
		$pushed = 0;
		$skipped = 0;
		$readOnly = false;
		$toAddToAlbum = [];
		/** @var array<string, string> $linkedExternalIds photoId => immichAssetId */
		$linkedExternalIds = [];

		foreach ($this->photos->findLiveByTrip($userId, $tripId) as $photo) {
			if ($photo->hidden) {
				continue;
			}
			if ($photo->externalSource === TripPhoto::EXTERNAL_IMMICH && $photo->externalId !== null) {
				if (!isset($existingAlbumAssets[$photo->externalId])) {
					$toAddToAlbum[] = $photo->externalId;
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
			try {
				$ctx = hash_init('sha1');
				hash_update_stream($ctx, $stream);
				$sha1 = hash_final($ctx);
				rewind($stream);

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
				$linkedExternalIds[$photo->id] = $uploaded['id'];
				if (!isset($existingAlbumAssets[$uploaded['id']])) {
					$toAddToAlbum[] = $uploaded['id'];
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

		if ($linkedExternalIds !== []) {
			$this->linkExternalIds($userId, $tripId, $linkedExternalIds);
		}

		if (!$readOnly && $toAddToAlbum !== []) {
			$uniqueToAdd = array_values(array_unique($toAddToAlbum));
			try {
				$this->immich->addAssetsToAlbum($apiKey, $targetAlbumId, $uniqueToAdd);
				$pushed = count($uniqueToAdd);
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
			'trip' => Serializer::toArray($updatedTrip),
		];
	}

	/** @param array<string, string> $linkedExternalIds photoId => immichAssetId */
	private function linkExternalIds(string $userId, string $tripId, array $linkedExternalIds): void {
		$this->connection->beginTransaction();
		try {
			$version = $this->clock->next($userId);
			$trip = $this->liveTrip($userId, $tripId);
			$updatedAny = false;
			foreach ($this->photos->findLiveByTrip($userId, $tripId) as $photo) {
				if (!isset($linkedExternalIds[$photo->id])) {
					continue;
				}
				$photo->externalSource = TripPhoto::EXTERNAL_IMMICH;
				$photo->externalId = $linkedExternalIds[$photo->id];
				$this->stamper->stamp($photo, $version, ['externalSource', 'externalId']);
				$this->photos->update($photo);
				$updatedAny = true;
			}
			if (!$updatedAny) {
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

	/** @throws NotFound */
	private function liveTrip(string $userId, string $tripId): Trip {
		$trip = $this->trips->findOwned($userId, $tripId);
		if ($trip === null || $trip->deleted) {
			throw new NotFound('Trip ' . $tripId . ' not found');
		}
		return $trip;
	}
}
