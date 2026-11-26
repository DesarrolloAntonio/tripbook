<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Db\PlaceFilter;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\RestEntities;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\Serializer;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * REST API for places, for the web UI and scripts (sync clients use the sync endpoints).
 * Semantics (ETag, If-Match, status codes): docs/sync-protocol.md, section "REST API".
 *
 * Writable fields: name (required on create), description, latitude and longitude (both or
 * neither), locationText, category, status, rating, link, sourceUrl, tags, coverPhotoId. They
 * are sent as a JSON object body and are not listed in this spec because they are validated
 * by the server, not declared as parameters.
 *
 * @psalm-import-type TripbookSyncPlace from ResponseDefinitions
 * @psalm-import-type TripbookDeleted from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class PlaceController extends OCSController {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly RestEntities $rest,
		private readonly PlaceRepository $places,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List places
	 *
	 * Live places of the user ordered by name. Filters combine with AND.
	 *
	 * @param ?string $category Only this category: general, place, hotel, tour or route
	 * @param ?string $status Only this status: planned or visited
	 * @param ?string $collection Only places with a live membership in this collection id
	 * @param ?string $tag Only places with this tag (exact, case-insensitive)
	 * @param ?string $search Case-insensitive text found in the name, location text or description
	 * @param int<1, 500> $limit Page size
	 * @param int<0, max> $offset Places to skip
	 * @return DataResponse<Http::STATUS_OK, list<TripbookSyncPlace>, array{}>|DataResponse<Http::STATUS_BAD_REQUEST, TripbookError, array{}>
	 *
	 * 200: The page of places
	 * 400: A filter or paging parameter is invalid
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/places')]
	public function index(?string $category = null, ?string $status = null, ?string $collection = null, ?string $tag = null, ?string $search = null, int $limit = 200, int $offset = 0): DataResponse {
		$errors = $this->rest->integerErrors($this->request, ['limit', 'offset']);
		if ($category !== null && !in_array($category, PlaceValidator::CATEGORIES, true)) {
			$errors['category'] = 'must be one of: ' . implode(', ', PlaceValidator::CATEGORIES);
		}
		if ($status !== null && !in_array($status, PlaceValidator::STATUSES, true)) {
			$errors['status'] = 'must be one of: ' . implode(', ', PlaceValidator::STATUSES);
		}
		if ($collection !== null && !Uuid::isV7($collection)) {
			$errors['collection'] = 'must be a lowercase UUID v7';
		}
		if ($errors !== []) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $errors);
		}

		$places = $this->places->search($this->rest->userId(), new PlaceFilter($category, $status, $collection, $tag, $search, $limit, $offset));
		/** @var list<TripbookSyncPlace> $rows Serializer rows have the documented shape */
		$rows = array_map(Serializer::toArray(...), $places);
		return new DataResponse($rows);
	}

	/**
	 * Get a place
	 *
	 * @param string $id Place id
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncPlace, array{ETag: string}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: The place; `ETag` is its version
	 * 404: Unknown, deleted or other user's place
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/places/{id}')]
	public function show(string $id): DataResponse {
		/** @var DataResponse<Http::STATUS_OK, TripbookSyncPlace, array{ETag: string}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}> */
		return $this->rest->show($this->places, $id);
	}

	/**
	 * Create a place
	 *
	 * The body is the place's fields; `id` is optional (a lowercase UUID v7), the server
	 * generates one when missing.
	 *
	 * @return DataResponse<Http::STATUS_CREATED, TripbookSyncPlace, array{ETag: string}>|DataResponse<Http::STATUS_CONFLICT, TripbookSyncPlace, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 201: Created; `ETag` is its version
	 * 400: Invalid field or id; `errors` names the fields
	 * 404: The id belongs to another user
	 * 409: The id already exists; the body is the existing place
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/places')]
	public function create(): DataResponse {
		/** @var DataResponse<Http::STATUS_CREATED, TripbookSyncPlace, array{ETag: string}>|DataResponse<Http::STATUS_CONFLICT, TripbookSyncPlace, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}> */
		return $this->rest->create(EntityType::Place->value, $this->places, $this->request);
	}

	/**
	 * Update a place
	 *
	 * Only the fields sent change. `If-Match` is required: the version the client last read,
	 * `"3"` or `3`. If another writer changed one of the sent fields since that version, nothing
	 * is applied and the response is 412 with the current place.
	 *
	 * @param string $id Place id
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncPlace, array{ETag: string}>|DataResponse<Http::STATUS_PRECONDITION_FAILED, TripbookSyncPlace, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_PRECONDITION_REQUIRED, TripbookError, array{}>
	 *
	 * 200: Updated (or nothing to change); `ETag` is the version
	 * 400: Invalid field, or `If-Match` is not a version number
	 * 404: Unknown, deleted or other user's place
	 * 412: A sent field changed after the `If-Match` version; the body is the current place
	 * 428: No `If-Match` header
	 */
	#[NoAdminRequired]
	#[RequestHeader(name: 'if-match', description: 'Version of the place the update is based on, e.g. "3"')]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/places/{id}')]
	public function update(string $id): DataResponse {
		/** @var DataResponse<Http::STATUS_OK, TripbookSyncPlace, array{ETag: string}>|DataResponse<Http::STATUS_PRECONDITION_FAILED, TripbookSyncPlace, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_PRECONDITION_REQUIRED, TripbookError, array{}> */
		return $this->rest->update(EntityType::Place->value, $this->places, $this->request, $this->request->getHeader('if-match'), $id);
	}

	/**
	 * Delete a place
	 *
	 * Also deletes its photos and memberships. The place stays as a tombstone for sync.
	 *
	 * @param string $id Place id
	 * @return DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Deleted; `version` is the version of the deletion
	 * 404: Unknown, already deleted or other user's place
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/places/{id}')]
	public function destroy(string $id): DataResponse {
		/** @var DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}> */
		return $this->rest->delete(EntityType::Place->value, $this->places, $id);
	}
}
