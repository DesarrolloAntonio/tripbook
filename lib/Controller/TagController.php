<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\TagCounts;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * The tags in use, for the tag filter of the web UI.
 *
 * @psalm-import-type TripbookTagCount from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class TagController extends OCSController {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly CurrentUser $currentUser,
		private readonly TagCounts $tags,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List the tags
	 *
	 * Tags of the user's live places with the number of places using each. Tags that differ
	 * only in case are one tag. Most used first, then by name.
	 *
	 * @return DataResponse<Http::STATUS_OK, list<TripbookTagCount>, array{}>
	 *
	 * 200: The tags
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/tags')]
	public function index(): DataResponse {
		return new DataResponse($this->tags->forUser($this->currentUser->id()));
	}
}
