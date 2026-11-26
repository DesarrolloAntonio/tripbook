<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Exception\ClientForbidden;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Sync\PullService;
use OCA\Tripbook\Sync\PushService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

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
		private readonly IUserSession $userSession,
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
	 * `reset` true the client must wipe its synced state and pull again from cursor 0.
	 *
	 * @param int<0, max> $cursor Last cursor the client fully applied; 0 downloads everything
	 * @param int<1, 1000> $limit Rows per page before the last version is completed
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncPullPage, array{}>|DataResponse<Http::STATUS_BAD_REQUEST, TripbookError, array{}>
	 *
	 * 200: A page of changes, or a reset request
	 * 400: cursor or limit is not an integer in range
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/sync/pull')]
	public function pull(int $cursor = 0, int $limit = 500): DataResponse {
		// The default limit is a literal (= PullService::DEFAULT_LIMIT): the OpenAPI extractor
		// does not resolve class constants. The framework enforces the documented ranges (400,
		// empty body) but casts first, so "abc" or "1.5" would silently become 0 or 1: check
		// the raw values. getParams(), not getParam(), which the extractor would document as
		// extra untyped parameters.
		$params = $this->request->getParams();
		$errors = [];
		foreach (['cursor', 'limit'] as $name) {
			/** @var mixed $raw */
			$raw = $params[$name] ?? null;
			if ($raw !== null && !is_int($raw) && !(is_string($raw) && preg_match('/^\d{1,18}\z/', $raw) === 1)) {
				$errors[$name] = 'must be an integer';
			}
		}
		if ($errors !== []) {
			return self::badRequest($errors);
		}

		/** @var TripbookSyncPullPage $page Serializer rows have the documented shapes */
		$page = $this->pullService->pull($this->userId(), $cursor, $limit);
		return new DataResponse($page);
	}

	/**
	 * Upload local changes
	 *
	 * Mutations are applied in order, each one atomically with the record of its
	 * mutationId, so a batch can be resent safely: mutations already handled are not applied
	 * again and are answered with their original result and `replayed` true (status
	 * "applied" and reason "already_applied" once that result is older than 30 days). Resend from the first mutation
	 * after `lastMutationId` if the response holds fewer results than mutations sent.
	 *
	 * @param string $clientId UUID v7 of this installation, generated once and kept on the device
	 * @param list<TripbookSyncMutation> $mutations At most 200, with strictly increasing mutationId
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncPushResponse, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN, TripbookError, array{}>
	 *
	 * 200: One result per handled mutation, in order
	 * 400: Malformed request; nothing was applied
	 * 403: The clientId belongs to another user
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/sync/push')]
	public function push(string $clientId = '', array $mutations = []): DataResponse {
		try {
			return new DataResponse($this->pushService->push($this->userId(), $clientId, $mutations));
		} catch (ValidationFailed $e) {
			return self::badRequest($e->errors);
		} catch (ClientForbidden) {
			return new DataResponse(['message' => 'This clientId belongs to another user', 'errors' => ['clientId' => 'belongs to another user']], Http::STATUS_FORBIDDEN);
		}
	}

	/**
	 * @param array<string, string> $errors
	 * @return DataResponse<Http::STATUS_BAD_REQUEST, TripbookError, array{}>
	 */
	private static function badRequest(array $errors): DataResponse {
		$message = implode('; ', array_map(static fn (string $field, string $error): string => $field . ' ' . $error, array_keys($errors), $errors));
		return new DataResponse(['message' => $message, 'errors' => $errors], Http::STATUS_BAD_REQUEST);
	}

	/** #[NoAdminRequired] without #[PublicPage]: the framework only calls us for a logged-in user. */
	private function userId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new \LogicException('No user in session');
		}
		return $user->getUID();
	}
}
