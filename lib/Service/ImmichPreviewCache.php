<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\TooLarge;
use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\Http\ImmichClient;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\GenericFileException;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;

/**
 * Disk cache in Nextcloud AppData (`immich-previews/<userHash>/<assetId>-<size>.<ext>`) for
 * Immich thumbnails and previews. Keeps zero copies in the user's Nextcloud Files while avoiding
 * repeated network fetches against the Immich server.
 */
class ImmichPreviewCache {
	private const string ROOT_FOLDER = 'immich-previews';

	/** Requests up to this pixel dimension use Immich's small `thumbnail`; larger use `preview`. */
	private const int THUMBNAIL_MAX_DIMENSION = 400;

	/** @var array<string, string> accepted MIME types to file extensions */
	private const array EXTENSIONS = [
		'image/webp' => 'webp',
		'image/jpeg' => 'jpg',
		'image/png' => 'png',
	];

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IAppDataFactory $appDataFactory,
		private readonly ImmichClient $immich,
		private readonly ImmichCredentials $credentials,
	) {
	}

	/**
	 * Returns a cached Immich preview as an `ISimpleFile`, fetching and caching it on miss.
	 *
	 * @throws NotFound Immich unconfigured, user has no API key, or asset unavailable
	 */
	public function getOrFetch(string $userId, string $assetId, int $width, int $height): ISimpleFile {
		$safeAsset = preg_replace('/[^a-zA-Z0-9_-]/', '', $assetId);
		if ($safeAsset === null || $safeAsset === '') {
			throw new NotFound('Invalid Immich asset id');
		}
		$size = max($width, $height) <= self::THUMBNAIL_MAX_DIMENSION
			? ImmichClient::SIZE_THUMBNAIL
			: ImmichClient::SIZE_PREVIEW;

		$folder = $this->userFolder($userId);
		$cached = $this->findCached($folder, $safeAsset, $size);
		if ($cached !== null) {
			return $cached;
		}

		$apiKey = $this->credentials->getKey($userId);
		if ($apiKey === null || !$this->immich->isConfigured()) {
			throw new NotFound('Immich is not connected for this user');
		}

		try {
			$downloaded = $this->immich->downloadThumbnail($apiKey, $safeAsset, $size);
		} catch (UpstreamFailed|TooLarge $e) {
			throw new NotFound('Could not fetch Immich preview', 0, $e);
		}

		$stream = $downloaded['stream'];
		try {
			$bytes = stream_get_contents($stream);
		} finally {
			fclose($stream);
		}
		if (!is_string($bytes) || $bytes === '') {
			throw new NotFound('Empty Immich preview');
		}

		$mime = self::detectMime($downloaded['mime'], $bytes);
		$ext = self::EXTENSIONS[$mime] ?? null;
		if ($ext === null) {
			throw new NotFound('Unsupported Immich preview format');
		}

		$fileName = $safeAsset . '-' . $size . '.' . $ext;
		try {
			return $folder->newFile($fileName, $bytes);
		} catch (NotPermittedException|GenericFileException) {
			// Concurrent request may have written the same cache entry first.
			$existing = $this->findCached($folder, $safeAsset, $size);
			if ($existing !== null) {
				return $existing;
			}
			throw new NotFound('Could not store Immich preview');
		}
	}

	/** Removes cached previews whose modification time is older than `$cutoffTimestamp`. */
	public function purgeOlderThan(int $cutoffTimestamp): void {
		$appData = $this->appDataFactory->get(Application::APP_ID);
		try {
			$root = $appData->getFolder(self::ROOT_FOLDER);
		} catch (NotFoundException) {
			return;
		}
		foreach ($root->getDirectoryListing() as $entry) {
			if (!$entry instanceof ISimpleFolder) {
				continue;
			}
			foreach ($entry->getDirectoryListing() as $file) {
				if ($file instanceof ISimpleFile && $file->getMTime() < $cutoffTimestamp) {
					try {
						$file->delete();
					} catch (NotFoundException|NotPermittedException) {
						// Already removed concurrently.
					}
				}
			}
		}
	}

	private function userFolder(string $userId): ISimpleFolder {
		$appData = $this->appDataFactory->get(Application::APP_ID);
		try {
			$root = $appData->getFolder(self::ROOT_FOLDER);
		} catch (NotFoundException) {
			try {
				$root = $appData->newFolder(self::ROOT_FOLDER);
			} catch (NotPermittedException) {
				$root = $appData->getFolder(self::ROOT_FOLDER);
			}
		}
		return $root->getOrCreateFolder(hash('sha256', $userId));
	}

	private function findCached(ISimpleFolder $folder, string $safeAsset, string $size): ?ISimpleFile {
		foreach (self::EXTENSIONS as $ext) {
			$name = $safeAsset . '-' . $size . '.' . $ext;
			if ($folder->fileExists($name)) {
				try {
					return $folder->getFile($name);
				} catch (NotFoundException) {
					continue;
				}
			}
		}
		return null;
	}

	private static function detectMime(string $declaredMime, string $bytes): string {
		if (isset(self::EXTENSIONS[$declaredMime])) {
			return $declaredMime;
		}
		$finfo = new \finfo(FILEINFO_MIME_TYPE);
		$detected = $finfo->buffer($bytes);
		return is_string($detected) ? strtolower($detected) : '';
	}
}
