<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Http\ImmichClient;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\ImmichCredentials;
use OCA\Tripbook\Service\RestEntities;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * Per-user Immich connection settings and album browsing. The server base URL is configured by
 * the Nextcloud administrator; each user supplies their own read-only Immich API key.
 *
 * @psalm-import-type TripbookImmichStatus from ResponseDefinitions
 * @psalm-import-type TripbookImmichAlbum from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class ImmichController extends OCSController {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly CurrentUser $currentUser,
		private readonly ImmichClient $immich,
		private readonly ImmichCredentials $credentials,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Get Immich connection status for the current user
	 *
	 * Never returns the stored API key; reports whether the admin configured an Immich server
	 * URL and whether the user has a connected API key.
	 *
	 * @return DataResponse<Http::STATUS_OK, TripbookImmichStatus, array{}>
	 *
	 * 200: Connection status
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/immich/status')]
	public function status(): DataResponse {
		$userId = $this->currentUser->id();
		return new DataResponse($this->statusPayload($userId));
	}

	/**
	 * Connect or replace the user's Immich API key
	 *
	 * Verifies the key against the admin-configured Immich server before storing it encrypted.
	 * At most 15 requests per minute and user (more gives 429).
	 *
	 * @param string $apiKey Personal Immich API key (read permissions: album.read, asset.read, asset.view)
	 * @return DataResponse<Http::STATUS_OK, TripbookImmichStatus, array{}>|DataResponse<Http::STATUS_BAD_REQUEST, TripbookError, array{}>
	 *
	 * 200: Verified and saved; returns updated connection status
	 * 400: Immich is not configured, key is empty, or Immich rejected the key
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 15, period: 60)]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/immich/credentials')]
	public function saveCredentials(string $apiKey): DataResponse {
		if (!$this->immich->isConfigured()) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, ['apiKey' => 'Immich is not configured on this server']);
		}
		$trimmed = trim($apiKey);
		if ($trimmed === '' || strlen($trimmed) > 512) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, ['apiKey' => 'must be a non-empty API key']);
		}
		if (!$this->immich->validateKey($trimmed)) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, ['apiKey' => 'could not connect to Immich with this API key']);
		}
		$userId = $this->currentUser->id();
		$this->credentials->setKey($userId, $trimmed);
		return new DataResponse($this->statusPayload($userId));
	}

	/**
	 * Disconnect Immich for the current user
	 *
	 * Deletes the user's stored Immich API key. Existing trip photo rows remain untouched.
	 *
	 * @return DataResponse<Http::STATUS_OK, TripbookImmichStatus, array{}>
	 *
	 * 200: Disconnected; returns updated connection status
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/immich/credentials')]
	public function deleteCredentials(): DataResponse {
		$userId = $this->currentUser->id();
		$this->credentials->deleteKey($userId);
		return new DataResponse($this->statusPayload($userId));
	}

	/**
	 * List the user's Immich albums
	 *
	 * Fetches album metadata from Immich using the user's stored API key. At most 30 requests
	 * per minute and user (more gives 429).
	 *
	 * @return DataResponse<Http::STATUS_OK, list<TripbookImmichAlbum>, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_BAD_GATEWAY, TripbookError, array{}>
	 *
	 * 200: The user's Immich albums
	 * 400: Immich is not configured or the user has no connected API key
	 * 502: Immich did not answer or rejected the stored API key
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/immich/albums')]
	public function albums(): DataResponse {
		if (!$this->immich->isConfigured()) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, ['immich' => 'Immich is not configured on this server']);
		}
		$apiKey = $this->credentials->getKey($this->currentUser->id());
		if ($apiKey === null) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, ['immich' => 'Connect your Immich API key in settings first']);
		}
		$albums = $this->immich->listAlbums($apiKey);
		if ($albums === null) {
			return RestEntities::error(Http::STATUS_BAD_GATEWAY, ['immich' => 'Could not load albums from Immich']);
		}
		return new DataResponse($albums);
	}

	/** @return TripbookImmichStatus */
	private function statusPayload(string $userId): array {
		$configured = $this->immich->isConfigured();
		$apiKey = $configured ? $this->credentials->getKey($userId) : null;
		$connected = $apiKey !== null;
		return [
			'configured' => $configured,
			'connected' => $connected,
			'publicUrl' => $this->immich->publicUrl(),
			'serverVersion' => $connected ? $this->immich->serverVersion($apiKey) : null,
		];
	}
}
