<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Db\PlaceFilter;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\PlaceListing;
use OCA\Tripbook\Service\RestEntities;
use OCA\Tripbook\Sync\EntityType;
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
 * @psalm-import-type TripbookPlaceListItem from ResponseDefinitions
 * @psalm-import-type TripbookDeleted from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class PlaceController extends OCSController {
	private const string HIDDEN_HEADER = 'X-Tripbook-Hidden-No-Travel';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly RestEntities $rest,
		private readonly PlaceRepository $places,
		private readonly PlaceListing $listing,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List places
	 *
	 * Live places of the user, each with the user's drive time (`travel`, null when none was
	 * calculated). Filters combine with AND. Ties in the sort are ordered by id.
	 *
	 * @param ?string $category Only this category: general, place, hotel, tour or route
	 * @param ?string $status Only this status: planned or visited
	 * @param ?string $collection Only places with a live membership in this collection id
	 * @param ?string $tag Only places with this tag (exact, case-insensitive)
	 * @param ?string $search Case-insensitive text found in the name, location text or description
	 * @param ?int $minRating Only places rated at least this (1 to 5); unrated places never match
	 * @param ?int $maxDriveSeconds Only places at most this many seconds from home; places without a drive time never match
	 * @param 'name'|'updated'|'rating'|'travel' $sort Sort key; unrated places and places without a drive time come last
	 * @param ?('asc'|'desc') $order Sort direction; descending for `updated` and `rating`, ascending otherwise when omitted
	 * @param int<1, 500> $limit Page size
	 * @param int<0, max> $offset Places to skip
	 * @return DataResponse<Http::STATUS_OK, list<TripbookPlaceListItem>, array{'X-Tripbook-Hidden-No-Travel': numeric-string}>|DataResponse<Http::STATUS_BAD_REQUEST, TripbookError, array{}>
	 *
	 * 200: The page of places; `X-Tripbook-Hidden-No-Travel` counts the places that `maxDriveSeconds` hid only because their drive time is unknown (0 without that filter)
	 * 400: A filter, sort or paging parameter is invalid
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/places')]
	public function index(?string $category = null, ?string $status = null, ?string $collection = null, ?string $tag = null, ?string $search = null, ?int $minRating = null, ?int $maxDriveSeconds = null, string $sort = PlaceFilter::SORT_NAME, ?string $order = null, int $limit = 200, int $offset = 0): DataResponse {
		$errors = $this->rest->integerErrors($this->request, ['minRating', 'maxDriveSeconds', 'limit', 'offset']);
		$filter = new PlaceFilter($category, $status, $collection, $tag, $search, $minRating, $maxDriveSeconds, $sort, $order ?? PlaceFilter::defaultOrder($sort), $limit, $offset);
		$errors += self::filterErrors($filter);
		if ($errors !== []) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $errors);
		}

		$page = $this->listing->list($this->rest->userId(), $filter);
		return new DataResponse($page->items, Http::STATUS_OK, [self::HIDDEN_HEADER => (string)$page->hiddenWithoutDriveTime]);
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

	/** @return array<string, string> the invalid fields of the filter, by name */
	private static function filterErrors(PlaceFilter $filter): array {
		$errors = [];
		if ($filter->category !== null && !in_array($filter->category, PlaceValidator::CATEGORIES, true)) {
			$errors['category'] = 'must be one of: ' . implode(', ', PlaceValidator::CATEGORIES);
		}
		if ($filter->status !== null && !in_array($filter->status, PlaceValidator::STATUSES, true)) {
			$errors['status'] = 'must be one of: ' . implode(', ', PlaceValidator::STATUSES);
		}
		if ($filter->collectionId !== null && !Uuid::isV7($filter->collectionId)) {
			$errors['collection'] = 'must be a lowercase UUID v7';
		}
		if ($filter->minRating !== null && ($filter->minRating < PlaceValidator::MIN_RATING || $filter->minRating > PlaceValidator::MAX_RATING)) {
			$errors['minRating'] = 'must be ' . PlaceValidator::MIN_RATING . ' to ' . PlaceValidator::MAX_RATING;
		}
		if ($filter->maxDriveSeconds !== null && $filter->maxDriveSeconds < 0) {
			$errors['maxDriveSeconds'] = 'must not be negative';
		}
		if (!in_array($filter->sort, PlaceFilter::SORTS, true)) {
			$errors['sort'] = 'must be one of: ' . implode(', ', PlaceFilter::SORTS);
		}
		if (!in_array($filter->order, PlaceFilter::ORDERS, true)) {
			$errors['order'] = 'must be one of: ' . implode(', ', PlaceFilter::ORDERS);
		}
		return $errors;
	}
}
