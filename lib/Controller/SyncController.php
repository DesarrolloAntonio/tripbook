<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Exception\ClientForbidden;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\RestEntities;
use OCA\Tripbook\Sync\PullService;
use OCA\Tripbook\Sync\PushService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * Offline-first sync endpoints. Protocol: docs/sync-protocol.md.
 *
 * @psalm-import-type TripbookSyncPullPage from ResponseDefinitions
 * @psalm-import-type TripbookSyncMutation from ResponseDefinitions
 * @psalm-import-type TripbookSyncPushResponse from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class SyncController extends OCSController {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly CurrentUser $currentUser,
		private readonly PullService $pullService,
		private readonly PushService $pushService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Download the changes made after a cursor
	 *
	 * A page never splits a version, so it can hold more than `limit` rows when one version
	 * touched many rows. Keep pulling with the returned cursor while `hasMore` is true. With
	 * `reset` true the client must wipe its synced state and pull again from cursor 0. Send back
	 * the `purgedVersion` of each page with its cursor: without it, a long download may be reset
	 * before it ends. At most 120 requests per minute and user (more gives 429).
	 *
	 * @param int<0, max> $cursor Last cursor the client fully applied; 0 downloads everything
	 * @param int<1, 1000> $limit Rows per page before the last version is completed
	 * @param int<0, max>|null $purgedVersion The purgedVersion of the page that gave the cursor
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncPullPage, array{}>|DataResponse<Http::STATUS_BAD_REQUEST, TripbookError, array{}>
	 *
	 * 200: A page of changes, or a reset request
	 * 400: cursor, limit or purgedVersion is not an integer in range
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 60)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/sync/pull')]
	public function pull(int $cursor = 0, int $limit = 500, ?int $purgedVersion = null): DataResponse {
		// The default limit is a literal (= PullService::DEFAULT_LIMIT): the OpenAPI extractor
		// does not resolve class constants. The framework enforces the documented ranges (400,
		// empty body) but casts first, so "abc" or "1.5" would silently become 0 or 1: check
		// the raw values. getParams(), not getParam(), which the extractor would document as
		// extra untyped parameters.
		$params = $this->request->getParams();
		$errors = [];
		foreach (['cursor', 'limit', 'purgedVersion'] as $name) {
			/** @var mixed $raw */
			$raw = $params[$name] ?? null;
			if ($raw !== null && !is_int($raw) && !(is_string($raw) && preg_match('/^\d{1,18}\z/', $raw) === 1)) {
				$errors[$name] = 'must be an integer';
			}
		}
		if ($errors !== []) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $errors);
		}

		/** @var TripbookSyncPullPage $page Serializer rows have the documented shapes */
		$page = $this->pullService->pull($this->currentUser->id(), $cursor, $limit, $purgedVersion);
		return new DataResponse($page);
	}

	/**
	 * Upload local changes
	 *
	 * Mutations are applied in order, each one atomically with the record of its
	 * mutationId, so a batch can be resent safely: mutations already handled are not applied
	 * again and are answered with their original result and `replayed` true (status
	 * "expired" and reason "result_purged" once that result is older than 30 days). Resend
	 * from the first mutation after `lastMutationId` if the response holds fewer results than
	 * mutations sent. At most 2 MB per request (more gives 413) and 60 requests per minute
	 * and user (more gives 429).
	 *
	 * @param string $clientId UUID v7 of this installation, generated once and kept on the device
	 * @param list<TripbookSyncMutation> $mutations At most 200, with strictly increasing mutationId
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncPushResponse, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_REQUEST_ENTITY_TOO_LARGE, TripbookError, array{}>
	 *
	 * 200: One result per handled mutation, in order
	 * 400: Malformed request; nothing was applied
	 * 403: The clientId belongs to another user
	 * 413: Request body exceeds 2 MB
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	#[RequestHeader(name: 'content-length', description: 'Size of the body in bytes, at most 2097152')]
	#[ApiRoute(verb: 'POST', url: '/api/v1/sync/push')]
	public function push(string $clientId = '', array $mutations = []): DataResponse {
		$length = $this->request->getHeader('content-length');
		if ($length !== '' && (int)$length > PushService::MAX_PAYLOAD_BYTES) {
			return self::tooLarge();
		}
		$encoded = json_encode($mutations);
		if ($encoded !== false && strlen($encoded) > PushService::MAX_PAYLOAD_BYTES) {
			return self::tooLarge();
		}
		try {
			/** @var TripbookSyncPushResponse $response */
			$response = $this->pushService->push($this->currentUser->id(), $clientId, $mutations);
			return new DataResponse($response);
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		} catch (ClientForbidden) {
			return RestEntities::error(Http::STATUS_FORBIDDEN, ['clientId' => 'belongs to another user']);
		}
	}

	/** @return DataResponse<Http::STATUS_REQUEST_ENTITY_TOO_LARGE, TripbookError, array{}> */
	private static function tooLarge(): DataResponse {
		return RestEntities::error(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, ['body' => 'must be at most ' . PushService::MAX_PAYLOAD_BYTES . ' bytes']);
	}
}
