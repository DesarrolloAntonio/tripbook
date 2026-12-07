<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\RestEntities;
use OCA\Tripbook\Service\SettingsService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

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
		private readonly CurrentUser $currentUser,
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
		return new DataResponse($this->settings->get($this->currentUser->id()));
	}

	/**
	 * Change the settings
	 *
	 * The body is a JSON object with any of `home` (`{lat, lon, label}` or `null` to clear it),
	 * `photoFolder` (a relative folder path in the user's files; existing photos are not
	 * moved) and `matchRadiusM` (50 to 5000: how many metres from a stop of a trip a place may
	 * be to be suggested as its place). Settings not sent stay as they are. A request that changes something takes a new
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
			return new DataResponse($this->settings->update($this->currentUser->id(), $changes));
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		}
	}
}
