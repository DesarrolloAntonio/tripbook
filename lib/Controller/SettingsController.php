<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\SettingsService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The user's settings: home point and photo folder.
 *
 * @psalm-import-type TripbookSyncSettings from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class SettingsController extends OCSController {
	/** Keys of getParams() that are not settings. */
	private const array NOT_SETTINGS = ['_route', 'format'];

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly SettingsService $settings,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Get the settings
	 *
	 * `version` is the sync version of the last change (0 when never changed).
	 *
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncSettings, array{}>
	 *
	 * 200: The settings
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/settings')]
	public function show(): DataResponse {
		return new DataResponse($this->settings->get($this->userId()));
	}

	/**
	 * Change the settings
	 *
	 * The body is a JSON object with any of `home` (`{lat, lon, label}` or `null` to clear it)
	 * and `photoFolder` (a relative folder path in the user's files; existing photos are not
	 * moved). Settings not sent stay as they are. A request that changes something takes a new
	 * sync version.
	 *
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncSettings, array{}>|DataResponse<Http::STATUS_BAD_REQUEST, TripbookError, array{}>
	 *
	 * 200: The settings after the change
	 * 400: A value is invalid; nothing was changed
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/settings')]
	public function update(): DataResponse {
		$changes = [];
		/** @var mixed $value */
		foreach ($this->request->getParams() as $name => $value) {
			if (!in_array($name, self::NOT_SETTINGS, true)) {
				/** @psalm-suppress MixedAssignment */
				$changes[(string)$name] = $value;
			}
		}
		try {
			return new DataResponse($this->settings->update($this->userId(), $changes));
		} catch (ValidationFailed $e) {
			$message = implode('; ', array_map(static fn (string $field, string $error): string => $field . ' ' . $error, array_keys($e->errors), $e->errors));
			return new DataResponse(['message' => $message, 'errors' => $e->errors], Http::STATUS_BAD_REQUEST);
		}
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
