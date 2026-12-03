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
use OCA\Tripbook\Service\TagCounts;
use OCA\Tripbook\Sync\TagRewriter;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * The tags in use, and renaming, merging or removing one on every place at once.
 *
 * The tag goes in the request body, not in the URL: a tag may hold any character, a slash too.
 *
 * @psalm-import-type TripbookTagCount from ResponseDefinitions
 * @psalm-import-type TripbookTagRewrite from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class TagController extends OCSController {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly CurrentUser $currentUser,
		private readonly TagCounts $tags,
		private readonly TagRewriter $rewriter,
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

	/**
	 * Rename a tag
	 *
	 * Renames the tag on every place that has it, ignoring case. Renaming it to a tag that
	 * already exists merges the two. Each changed place gets the version of the change, as a
	 * change of its `tags` field.
	 *
	 * @param string $tag The tag to rename
	 * @param string $name The new name, 1-64 characters
	 * @return DataResponse<Http::STATUS_OK, TripbookTagRewrite, array{}>|DataResponse<Http::STATUS_BAD_REQUEST, TripbookError, array{}>
	 *
	 * 200: Renamed; `places` is the number of places changed
	 * 400: Invalid name
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/tags/rename')]
	public function rename(string $tag, string $name): DataResponse {
		try {
			return new DataResponse(['places' => $this->rewriter->rename($this->currentUser->id(), $tag, $name)]);
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		}
	}

	/**
	 * Remove a tag
	 *
	 * Removes the tag, ignoring case, from every place that has it. Each changed place gets the
	 * version of the change, as a change of its `tags` field.
	 *
	 * @param string $tag The tag to remove
	 * @return DataResponse<Http::STATUS_OK, TripbookTagRewrite, array{}>
	 *
	 * 200: Removed; `places` is the number of places changed
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/tags/remove')]
	public function remove(string $tag): DataResponse {
		return new DataResponse(['places' => $this->rewriter->remove($this->currentUser->id(), $tag)]);
	}
}
