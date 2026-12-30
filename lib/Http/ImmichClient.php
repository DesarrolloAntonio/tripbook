<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Http;

use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Exception\ImmichForbidden;
use OCA\Tripbook\Exception\TooLarge;
use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\Service\PhotoFacts;
use OCA\Tripbook\Service\PhotoService;
use OCA\Tripbook\Service\ServiceUrl;
use OCA\Tripbook\Service\TripPhotoImporter;
use OCP\AppFramework\Http;
use OCP\IAppConfig;

/**
 * Client for an admin-configured Immich server (often on the local network).
 *
 * Accepts configured URLs with or without a trailing `/api` suffix and never follows redirects
 * or logs API keys.
 *
 * @psalm-type ImmichAlbum = array{id: string, name: string, assetCount: int, startDate: ?string, endDate: ?string, thumbnailAssetId: ?string}
 * @psalm-type ImmichAssetFacts = array{id: string, takenAt: ?string, latitude: ?float, longitude: ?float, checksum?: ?string}
 */
class ImmichClient {
	public const string SIZE_THUMBNAIL = 'thumbnail';
	public const string SIZE_PREVIEW = 'preview';
	public const string SIZE_FULLSIZE = 'fullsize';

	/** Page size for Immich POST /api/search/metadata date-range queries. */
	private const int SEARCH_PAGE_SIZE = 250;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly JsonFetcher $fetcher,
		private readonly FileDownloader $downloader,
		private readonly IAppConfig $config,
	) {
	}

	public function isConfigured(): bool {
		return $this->apiBase() !== null;
	}

	/** Optional browser-reachable Immich base URL (without trailing `/api` or `/`). */
	public function publicUrl(): ?string {
		$url = ServiceUrl::optional($this->config, ConfigLexicon::IMMICH_PUBLIC_URL);
		return $url === null ? null : self::stripApiSuffix($url);
	}

	/**
	 * Reads the Immich server version from `GET /server/version` (e.g. `3.4.2`), or null if
	 * Immich is unreachable or did not return major/minor/patch integers.
	 */
	public function serverVersion(string $apiKey): ?string {
		$base = $this->apiBase();
		if ($base === null || trim($apiKey) === '') {
			return null;
		}
		$raw = $this->fetcher->getFromConfiguredService($base . '/server/version', $this->headers($apiKey), [Http::STATUS_OK], false);
		if ($raw === null) {
			return null;
		}
		$major = $raw['major'] ?? null;
		$minor = $raw['minor'] ?? null;
		$patch = $raw['patch'] ?? null;
		if (!is_int($major) || !is_int($minor) || !is_int($patch) || $major < 0 || $minor < 0 || $patch < 0) {
			return null;
		}
		return $major . '.' . $minor . '.' . $patch;
	}

	/** Verifies that Immich is reachable and accepts the given API key. */
	public function validateKey(string $apiKey): bool {
		$base = $this->apiBase();
		if ($base === null || trim($apiKey) === '') {
			return false;
		}
		// Try /users/me first (works when user.read is granted); fall back to /albums so keys
		// scoped strictly to album.read + asset.read + asset.view still validate cleanly.
		if ($this->fetcher->getFromConfiguredService($base . '/users/me', $this->headers($apiKey), [Http::STATUS_OK], false) !== null) {
			return true;
		}
		return $this->fetcher->getFromConfiguredService($base . '/albums', $this->headers($apiKey), [Http::STATUS_OK], false) !== null;
	}

	/**
	 * Lists the user's Immich albums, newest start date first (then name).
	 *
	 * @return list<ImmichAlbum>|null null when Immich is not configured, unreachable, or rejected the key
	 */
	public function listAlbums(string $apiKey): ?array {
		$base = $this->apiBase();
		if ($base === null) {
			return null;
		}
		$raw = $this->fetcher->getFromConfiguredService($base . '/albums', $this->headers($apiKey), [Http::STATUS_OK], false);
		if ($raw === null) {
			return null;
		}
		$albums = [];
		/** @var mixed $entry */
		foreach ($raw as $entry) {
			if (!is_array($entry)) {
				continue;
			}
			/** @var mixed $rawId */
			$rawId = $entry['id'] ?? null;
			if (!is_string($rawId) || $rawId === '') {
				continue;
			}
			/** @var mixed $rawName */
			$rawName = $entry['albumName'] ?? null;
			$name = is_string($rawName) && trim($rawName) !== '' ? trim($rawName) : $rawId;
			/** @var mixed $rawThumb */
			$rawThumb = $entry['albumThumbnailAssetId'] ?? null;
			$albums[] = [
				'id' => $rawId,
				'name' => $name,
				'assetCount' => is_numeric($entry['assetCount'] ?? null) ? max(0, (int)$entry['assetCount']) : 0,
				'startDate' => self::isoDate($entry['startDate'] ?? null),
				'endDate' => self::isoDate($entry['endDate'] ?? null),
				'thumbnailAssetId' => is_string($rawThumb) && $rawThumb !== '' ? $rawThumb : null,
			];
		}
		usort($albums, static fn (array $a, array $b): int => [$a['startDate'] === null, $b['startDate'] ?? '', $a['name']] <=> [$b['startDate'] === null, $a['startDate'] ?? '', $b['name']]);
		return $albums;
	}

	/**
	 * Reads image assets of an Immich album (videos and non-images are ignored).
	 *
	 * Immich v1/v2 embeds `assets` directly in `GET /albums/{id}`, whereas Immich v3 omits
	 * `assets` from the album endpoint and serves them via `POST /search/metadata` with `albumIds`.
	 * Both shapes are supported.
	 *
	 * @return array{name: string, assets: list<ImmichAssetFacts>}|null null ONLY when the album does not exist (404) or id is invalid
	 * @throws UpstreamFailed when Immich is not configured, unreachable, or answered with a non-200/404 status
	 */
	public function getAlbum(string $apiKey, string $albumId): ?array {
		if (!self::isValidId($albumId)) {
			return null;
		}
		$base = $this->apiBase();
		if ($base === null) {
			throw new UpstreamFailed('Immich is not configured');
		}
		$response = $this->fetcher->getWithStatusFromConfiguredService($base . '/albums/' . rawurlencode($albumId), $this->headers($apiKey), false);
		if ($response === null) {
			throw new UpstreamFailed('Could not reach Immich');
		}
		if ($response['status'] === Http::STATUS_NOT_FOUND || self::isNotFoundBadRequest($response)) {
			return null;
		}
		if ($response['status'] !== Http::STATUS_OK || !is_array($response['data'])) {
			throw new UpstreamFailed('Could not read Immich album (HTTP ' . $response['status'] . ')');
		}
		$raw = $response['data'];
		/** @var mixed $rawAlbumName */
		$rawAlbumName = $raw['albumName'] ?? null;
		$name = is_string($rawAlbumName) && trim($rawAlbumName) !== '' ? trim($rawAlbumName) : $albumId;
		if (is_array($raw['assets'] ?? null)) {
			$assets = [];
			/** @var mixed $asset */
			foreach ($raw['assets'] as $asset) {
				$parsed = self::parseImageAsset($asset);
				if ($parsed !== null) {
					$assets[] = $parsed;
				}
			}
			return ['name' => $name, 'assets' => $assets];
		}
		if (!is_string($raw['id'] ?? null) && !is_string($rawAlbumName)) {
			throw new UpstreamFailed('Unexpected Immich album response');
		}
		$assets = $this->searchAssets($base, $apiKey, ['albumIds' => [$albumId]], TripPhotoImporter::MAX_FILES + 1);
		if ($assets === null) {
			throw new UpstreamFailed('Could not read Immich album assets');
		}
		return ['name' => $name, 'assets' => $assets];
	}

	/**
	 * Searches image assets taken between `$fromDate` and `$toDate` (inclusive YYYY-MM-DD calendar
	 * dates), up to `TripPhotoImporter::MAX_FILES`.
	 *
	 * @return list<ImmichAssetFacts>|null null when Immich is unavailable or rejected the request
	 */
	public function searchAssetsByDate(string $apiKey, string $fromDate, string $toDate): ?array {
		$base = $this->apiBase();
		if ($base === null) {
			return null;
		}
		return $this->searchAssets($base, $apiKey, [
			'takenAfter' => $fromDate . 'T00:00:00.000Z',
			'takenBefore' => $toDate . 'T23:59:59.999Z',
		], TripPhotoImporter::MAX_FILES);
	}

	/**
	 * Paginates `POST /search/metadata` for images matching `$filter`, up to `$maxItems`.
	 *
	 * @param array<string, mixed> $filter
	 * @return list<ImmichAssetFacts>|null
	 */
	private function searchAssets(string $base, string $apiKey, array $filter, int $maxItems): ?array {
		$assets = [];
		$seen = [];
		$page = 1;
		while (count($assets) < $maxItems) {
			$response = $this->fetcher->postToConfiguredService(
				$base . '/search/metadata',
				[
					'type' => 'IMAGE',
					'withExif' => true,
					...$filter,
					'page' => $page,
					'size' => self::SEARCH_PAGE_SIZE,
				],
				$this->headers($apiKey),
			);
			if ($response === null) {
				return null;
			}
			/** @var mixed $assetsBlock */
			$assetsBlock = $response['assets'] ?? null;
			if (!is_array($assetsBlock)) {
				break;
			}
			/** @var mixed $rawItems */
			$rawItems = $assetsBlock['items'] ?? null;
			if (!is_array($rawItems) || $rawItems === []) {
				break;
			}
			/** @var mixed $item */
			foreach ($rawItems as $item) {
				$parsed = self::parseImageAsset($item);
				if ($parsed !== null && !isset($seen[$parsed['id']])) {
					$seen[$parsed['id']] = true;
					$assets[] = $parsed;
					if (count($assets) >= $maxItems) {
						break 2;
					}
				}
			}
			/** @var mixed $nextPage */
			$nextPage = $assetsBlock['nextPage'] ?? null;
			if ($nextPage === null || $nextPage === '' || count($rawItems) < self::SEARCH_PAGE_SIZE) {
				break;
			}
			$page++;
		}
		return $assets;
	}

	/**
	 * Reads fresh capture date and GPS coordinates for a single Immich asset.
	 *
	 * @return array{takenAt: ?string, latitude: ?float, longitude: ?float}|null
	 */
	public function getAssetFacts(string $apiKey, string $assetId): ?array {
		$base = $this->apiBase();
		if ($base === null || !self::isValidId($assetId)) {
			return null;
		}
		$raw = $this->fetcher->getFromConfiguredService($base . '/assets/' . rawurlencode($assetId), $this->headers($apiKey), [Http::STATUS_OK], false);
		$parsed = self::parseImageAsset($raw);
		if ($parsed === null) {
			return null;
		}
		return [
			'takenAt' => $parsed['takenAt'],
			'latitude' => $parsed['latitude'],
			'longitude' => $parsed['longitude'],
		];
	}

	/**
	 * Downloads a rendered thumbnail/preview of an Immich asset (JPEG or WebP).
	 *
	 * @param self::SIZE_* $size
	 * @return array{stream: resource, mime: string}
	 * @throws TooLarge
	 * @throws UpstreamFailed
	 */
	public function downloadThumbnail(string $apiKey, string $assetId, string $size = self::SIZE_PREVIEW): array {
		$base = $this->apiBase();
		if ($base === null || !self::isValidId($assetId)) {
			throw new UpstreamFailed('Immich is not configured or asset id is invalid');
		}
		$url = $base . '/assets/' . rawurlencode($assetId) . '/thumbnail?size=' . rawurlencode($size);
		return $this->downloader->downloadFromConfiguredService($url, PhotoService::MAX_BYTES, ['x-api-key' => $apiKey]);
	}

	/**
	 * Creates a new Immich album (optionally pre-populated with asset ids).
	 *
	 * @param list<string> $assetIds
	 * @return array{id: string, name: string}
	 * @throws ImmichForbidden API key lacks `album.create` permission
	 * @throws UpstreamFailed Immich unreachable or returned an unexpected status
	 */
	public function createAlbum(string $apiKey, string $albumName, array $assetIds = []): array {
		$base = $this->apiBase();
		if ($base === null) {
			throw new UpstreamFailed('Immich is not configured');
		}
		$payload = ['albumName' => $albumName];
		if ($assetIds !== []) {
			$payload['assetIds'] = $assetIds;
		}
		$response = $this->fetcher->sendToConfiguredService('POST', $base . '/albums', $payload, $this->headers($apiKey));
		if ($response === null) {
			throw new UpstreamFailed('Could not create Immich album');
		}
		if ($response['status'] === Http::STATUS_FORBIDDEN || $response['status'] === Http::STATUS_UNAUTHORIZED) {
			throw new ImmichForbidden('Immich API key lacks permission to create albums');
		}
		if (($response['status'] !== Http::STATUS_CREATED && $response['status'] !== Http::STATUS_OK) || !is_array($response['data'])) {
			throw new UpstreamFailed('Could not create Immich album (HTTP ' . $response['status'] . ')');
		}
		/** @var mixed $rawId */
		$rawId = $response['data']['id'] ?? null;
		if (!is_string($rawId) || !self::isValidId($rawId)) {
			throw new UpstreamFailed('Immich did not return a valid album id');
		}
		/** @var mixed $rawName */
		$rawName = $response['data']['albumName'] ?? $albumName;
		return [
			'id' => $rawId,
			'name' => is_string($rawName) && trim($rawName) !== '' ? trim($rawName) : $albumName,
		];
	}

	/**
	 * Adds existing Immich assets to an album (idempotent on Immich's side) and returns the asset
	 * ids that Immich confirmed added or already present in the album.
	 *
	 * @param list<string> $assetIds
	 * @return list<string> asset ids confirmed in the album (`success: true` or `error: 'duplicate'`)
	 * @throws ImmichForbidden API key lacks `albumAsset.create` permission
	 * @throws UpstreamFailed Immich unreachable or returned an unexpected status
	 */
	public function addAssetsToAlbum(string $apiKey, string $albumId, array $assetIds): array {
		if ($assetIds === []) {
			return [];
		}
		$base = $this->apiBase();
		if ($base === null || !self::isValidId($albumId)) {
			throw new UpstreamFailed('Immich is not configured or album id is invalid');
		}
		$confirmed = [];
		foreach (array_chunk(array_values(array_unique($assetIds)), 200) as $chunk) {
			$response = $this->fetcher->sendToConfiguredService(
				'PUT',
				$base . '/albums/' . rawurlencode($albumId) . '/assets',
				['ids' => $chunk],
				$this->headers($apiKey),
			);
			if ($response === null) {
				throw new UpstreamFailed('Could not add assets to Immich album');
			}
			if ($response['status'] === Http::STATUS_FORBIDDEN || $response['status'] === Http::STATUS_UNAUTHORIZED) {
				throw new ImmichForbidden('Immich API key lacks permission to add assets to albums');
			}
			if ($response['status'] !== Http::STATUS_OK && $response['status'] !== Http::STATUS_CREATED) {
				throw new UpstreamFailed('Could not add assets to Immich album (HTTP ' . $response['status'] . ')');
			}
			if (is_array($response['data']) && array_is_list($response['data'])) {
				/** @var mixed $entry */
				foreach ($response['data'] as $entry) {
					if (!is_array($entry)) {
						continue;
					}
					/** @var mixed $id */
					$id = $entry['id'] ?? null;
					if (!is_string($id) || $id === '') {
						continue;
					}
					if (($entry['success'] ?? false) === true || ($entry['error'] ?? null) === 'duplicate') {
						$confirmed[] = $id;
					}
				}
			} else {
				foreach ($chunk as $id) {
					$confirmed[] = $id;
				}
			}
		}
		return array_values(array_unique($confirmed));
	}

	/**
	 * Uploads a local image file to Immich, using SHA-1 checksum deduplication so existing
	 * assets are reused without duplicating them.
	 *
	 * @param resource $stream rewound readable stream of the image file
	 * @return array{id: string, duplicate: bool}
	 * @throws ImmichForbidden API key lacks `asset.upload` permission
	 * @throws UpstreamFailed Immich unreachable or returned an unexpected status
	 */
	public function uploadAsset(
		string $apiKey,
		string $fileName,
		string $mime,
		$stream,
		string $fileCreatedAt,
		string $fileModifiedAt,
		string $deviceAssetId,
		string $sha1,
	): array {
		$base = $this->apiBase();
		if ($base === null) {
			throw new UpstreamFailed('Immich is not configured');
		}
		$multipart = [
			['name' => 'deviceAssetId', 'contents' => $deviceAssetId],
			['name' => 'deviceId', 'contents' => 'tripbook'],
			['name' => 'fileCreatedAt', 'contents' => $fileCreatedAt],
			['name' => 'fileModifiedAt', 'contents' => $fileModifiedAt],
			[
				'name' => 'assetData',
				'contents' => $stream,
				'filename' => $fileName,
				'headers' => ['Content-Type' => $mime],
			],
		];
		$response = $this->fetcher->postMultipartToConfiguredService(
			$base . '/assets',
			$multipart,
			[...$this->headers($apiKey), 'x-immich-checksum' => $sha1],
		);
		if ($response === null) {
			throw new UpstreamFailed('Could not upload asset to Immich');
		}
		if ($response['status'] === Http::STATUS_FORBIDDEN || $response['status'] === Http::STATUS_UNAUTHORIZED) {
			throw new ImmichForbidden('Immich API key lacks permission to upload assets');
		}
		if (($response['status'] !== Http::STATUS_CREATED && $response['status'] !== Http::STATUS_OK) || !is_array($response['data'])) {
			throw new UpstreamFailed('Could not upload asset to Immich (HTTP ' . $response['status'] . ')');
		}
		/** @var mixed $rawId */
		$rawId = $response['data']['id'] ?? null;
		if (!is_string($rawId) || !self::isValidId($rawId)) {
			throw new UpstreamFailed('Immich did not return a valid asset id');
		}
		/** @var mixed $status */
		$status = $response['data']['status'] ?? null;
		return [
			'id' => $rawId,
			'duplicate' => $response['status'] === Http::STATUS_OK || $status === 'duplicate',
		];
	}

	/** Normalized Immich API root ending in `/api`, or null when unconfigured. */
	private function apiBase(): ?string {
		$url = ServiceUrl::optional($this->config, ConfigLexicon::IMMICH_URL);
		if ($url === null) {
			return null;
		}
		return self::stripApiSuffix($url) . '/api';
	}

	private static function stripApiSuffix(string $url): string {
		$trimmed = rtrim($url, '/');
		return str_ends_with(strtolower($trimmed), '/api')
			? substr($trimmed, 0, -4)
			: $trimmed;
	}

	/** @return array<string, string> */
	private function headers(string $apiKey): array {
		return ['x-api-key' => $apiKey, 'Accept' => 'application/json'];
	}

	private static function isValidId(string $id): bool {
		return $id !== '' && strlen($id) <= 128 && preg_match('/^[a-zA-Z0-9_-]+$/', $id) === 1;
	}

	/**
	 * Immich v4 answers `GET /albums/{id}` for a missing or inaccessible album with HTTP 400
	 * (`{"message": "Not found or no album.read access"}`) instead of 404.
	 *
	 * @param array{status: int, data: array<array-key, mixed>|null} $response
	 */
	private static function isNotFoundBadRequest(array $response): bool {
		if ($response['status'] !== Http::STATUS_BAD_REQUEST || !is_array($response['data'])) {
			return false;
		}
		/** @var mixed $message */
		$message = $response['data']['message'] ?? null;
		return is_string($message) && stripos($message, 'not found') !== false;
	}

	/** @return ImmichAssetFacts|null */
	private static function parseImageAsset(mixed $asset): ?array {
		if (!is_array($asset)) {
			return null;
		}
		/** @var mixed $rawId */
		$rawId = $asset['id'] ?? null;
		if (!is_string($rawId) || !self::isValidId($rawId)) {
			return null;
		}
		/** @var mixed $type */
		$type = $asset['type'] ?? 'IMAGE';
		if (is_string($type) && strtoupper($type) !== 'IMAGE') {
			return null;
		}
		/** @var array<string, mixed> $exif */
		$exif = is_array($asset['exifInfo'] ?? null) ? $asset['exifInfo'] : [];
		/** @var mixed $rawZone */
		$rawZone = $exif['timeZone'] ?? null;
		$timeZone = is_string($rawZone) ? $rawZone : null;
		$takenAt = self::normalizeTakenAt($exif['dateTimeOriginal'] ?? null, $timeZone);
		if ($takenAt === null) {
			// When EXIF DateTimeOriginal is missing, Immich fills localDateTime with fileCreatedAt/createdAt
			// (upload/copy timestamp). Only accept localDateTime when it does not look like a file-time fallback.
			$local = self::normalizeTakenAt($asset['localDateTime'] ?? null, $timeZone);
			if ($local !== null && !self::matchesFileTimestamp($local, $asset)) {
				$takenAt = $local;
			}
		}
		/** @var mixed $rawFileName */
		$rawFileName = $asset['originalFileName'] ?? null;
		if ($takenAt === null && is_string($rawFileName)) {
			$takenAt = PhotoFacts::timeFromFilename($rawFileName);
		}
		$lat = self::coordinate($exif['latitude'] ?? null, 90.0);
		$lon = self::coordinate($exif['longitude'] ?? null, 180.0);
		if ($lat === null || $lon === null) {
			$lat = null;
			$lon = null;
		}
		/** @var mixed $rawChecksum */
		$rawChecksum = $asset['checksum'] ?? null;
		$checksum = is_string($rawChecksum) && trim($rawChecksum) !== '' ? trim($rawChecksum) : null;
		$parsed = [
			'id' => $rawId,
			'takenAt' => $takenAt,
			'latitude' => $lat,
			'longitude' => $lon,
		];
		if ($checksum !== null) {
			$parsed['checksum'] = $checksum;
		}
		return $parsed;
	}

	/**
	 * Whether a candidate `YYYY-MM-DDTHH:MM:SS` timestamp matches Immich's file/upload timestamps
	 * (within the same minute on the same day, ignoring timezone offset differences).
	 *
	 * @param array<array-key, mixed> $asset
	 */
	private static function matchesFileTimestamp(string $candidate, array $asset): bool {
		$candidateDate = substr($candidate, 0, 10);
		$candidateMinute = substr($candidate, 14, 2);
		foreach (['fileCreatedAt', 'fileModifiedAt', 'createdAt'] as $key) {
			/** @var mixed $raw */
			$raw = $asset[$key] ?? null;
			$normalized = self::normalizeTakenAt($raw, null);
			if ($normalized !== null && substr($normalized, 0, 10) === $candidateDate && substr($normalized, 14, 2) === $candidateMinute) {
				return true;
			}
		}
		return false;
	}

	private static function coordinate(mixed $value, float $max): ?float {
		if (!is_int($value) && !is_float($value)) {
			return null;
		}
		$coord = (float)$value;
		return is_finite($coord) && abs($coord) <= $max ? $coord : null;
	}

	private static function isoDate(mixed $value): ?string {
		if (!is_string($value) || preg_match('/^(\d{4}-\d{2}-\d{2})/', $value, $m) !== 1) {
			return null;
		}
		return $m[1];
	}

	/**
	 * Converts an Immich ISO timestamp (e.g. `2026-08-12T14:35:22+02:00` or `...Z` + IANA zone)
	 * to Tripbook's camera local wall-clock format `YYYY-MM-DDTHH:MM:SS`.
	 */
	public static function normalizeTakenAt(mixed $raw, ?string $timeZone = null): ?string {
		if (!is_string($raw) || $raw === '') {
			return null;
		}
		// UTC timestamp with an explicit IANA time zone: convert to local camera time.
		if (str_ends_with($raw, 'Z') && $timeZone !== null && $timeZone !== '') {
			try {
				$dt = new \DateTimeImmutable($raw);
				return $dt->setTimezone(new \DateTimeZone($timeZone))->format('Y-m-d\TH:i:s');
			} catch (\Throwable) {
				// Fall through to wall-clock extraction.
			}
		}
		if (preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2}:\d{2})/', $raw, $m) === 1) {
			return $m[1] . 'T' . $m[2];
		}
		return null;
	}
}
