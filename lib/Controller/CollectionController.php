<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Db\CollectionRepository;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\RestEntities;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\Serializer;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * REST API for collections (e.g. provinces). Same semantics as the places API.
 *
 * Writable fields: name (required on create) and description, sent as a JSON object body.
 *
 * @psalm-import-type TripbookSyncCollection from ResponseDefinitions
 * @psalm-import-type TripbookDeleted from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class CollectionController extends OCSController {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly RestEntities $rest,
		private readonly CurrentUser $currentUser,
		private readonly CollectionRepository $collections,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List collections
	 *
	 * Live collections of the user ordered by name.
	 *
	 * @param ?string $search Text found, whatever its case and accents, in the name or description
	 * @param int<1, 500> $limit Page size
	 * @param int<0, max> $offset Collections to skip
	 * @return DataResponse<Http::STATUS_OK, list<TripbookSyncCollection>, array{}>|DataResponse<Http::STATUS_BAD_REQUEST, TripbookError, array{}>
	 *
	 * 200: The page of collections
	 * 400: A paging parameter is invalid
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/collections')]
	public function index(?string $search = null, int $limit = 200, int $offset = 0): DataResponse {
		$errors = $this->rest->integerErrors($this->request, ['limit', 'offset']);
		if ($errors !== []) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $errors);
		}
		/** @var list<TripbookSyncCollection> $rows Serializer rows have the documented shape */
		$rows = array_map(Serializer::toArray(...), $this->collections->search($this->currentUser->id(), $search, $limit, $offset));
		return new DataResponse($rows);
	}

	/**
	 * Get a collection
	 *
	 * @param string $id Collection id
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncCollection, array{ETag: string}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: The collection; `ETag` is its version
	 * 404: Unknown, deleted or other user's collection
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/collections/{id}')]
	public function show(string $id): DataResponse {
		/** @var DataResponse<Http::STATUS_OK, TripbookSyncCollection, array{ETag: string}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}> */
		return $this->rest->show($this->collections, $id);
	}

	/**
	 * Create a collection
	 *
	 * The body is the collection's fields; `id` is optional (a lowercase UUID v7).
	 *
	 * @return DataResponse<Http::STATUS_CREATED, TripbookSyncCollection, array{ETag: string}>|DataResponse<Http::STATUS_CONFLICT, TripbookSyncCollection, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 201: Created; `ETag` is its version
	 * 400: Invalid field or id; `errors` names the fields
	 * 404: The id belongs to another user
	 * 409: The id already exists; the body is the existing collection
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/collections')]
	public function create(): DataResponse {
		/** @var DataResponse<Http::STATUS_CREATED, TripbookSyncCollection, array{ETag: string}>|DataResponse<Http::STATUS_CONFLICT, TripbookSyncCollection, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}> */
		return $this->rest->create(EntityType::Collection->value, $this->collections, $this->request);
	}

	/**
	 * Update a collection
	 *
	 * Only the fields sent change. `If-Match` is required (the version last read, `"3"` or
	 * `3`); a sent field changed since then gives 412 with the current collection and nothing
	 * is applied.
	 *
	 * @param string $id Collection id
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncCollection, array{ETag: string}>|DataResponse<Http::STATUS_PRECONDITION_FAILED, TripbookSyncCollection, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_PRECONDITION_REQUIRED, TripbookError, array{}>
	 *
	 * 200: Updated (or nothing to change); `ETag` is the version
	 * 400: Invalid field, or `If-Match` is not a version number
	 * 404: Unknown, deleted or other user's collection
	 * 412: A sent field changed after the `If-Match` version; the body is the current collection
	 * 428: No `If-Match` header
	 */
	#[NoAdminRequired]
	#[RequestHeader(name: 'if-match', description: 'Version of the collection the update is based on, e.g. "3"')]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/collections/{id}')]
	public function update(string $id): DataResponse {
		/** @var DataResponse<Http::STATUS_OK, TripbookSyncCollection, array{ETag: string}>|DataResponse<Http::STATUS_PRECONDITION_FAILED, TripbookSyncCollection, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_PRECONDITION_REQUIRED, TripbookError, array{}> */
		return $this->rest->update(EntityType::Collection->value, $this->collections, $this->request, $this->request->getHeader('if-match'), $id);
	}

	/**
	 * Delete a collection
	 *
	 * Also deletes its memberships (the places stay).
	 *
	 * @param string $id Collection id
	 * @return DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Deleted; `version` is the version of the deletion
	 * 404: Unknown, already deleted or other user's collection
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/collections/{id}')]
	public function destroy(string $id): DataResponse {
		/** @var DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}> */
		return $this->rest->delete(EntityType::Collection->value, $this->collections, $id);
	}
}
