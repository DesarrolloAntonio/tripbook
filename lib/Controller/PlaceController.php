<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Db\PlaceFilter;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\PlaceImporter;
use OCA\Tripbook\Service\PlaceListing;
use OCA\Tripbook\Service\RestEntities;
use OCA\Tripbook\Service\StopVisits;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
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
 * @psalm-import-type TripbookPlaceVisit from ResponseDefinitions
 * @psalm-import-type TripbookPlaceImportPreview from ResponseDefinitions
 * @psalm-import-type TripbookPlaceImportResult from ResponseDefinitions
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
		private readonly CurrentUser $currentUser,
		private readonly PlaceRepository $places,
		private readonly PlaceListing $listing,
		private readonly StopVisits $visits,
		private readonly PlaceImporter $importer,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List places
	 *
	 * Live places of the user, each with the user's drive time (`travel`, null when none was
	 * calculated). Filters combine with AND. Ties in the sort are ordered by id.
	 *
	 * @param ?string $category Only this category: general, place, hotel, tour, route or the id of a custom category
	 * @param ?string $status Only this status: planned or visited
	 * @param ?string $collection Only places with a live membership in this collection id
	 * @param ?string $tag Only places with this tag (exact, case-insensitive)
	 * @param ?list<string> $tags Only places carrying all of these tags (exact, case-insensitive; combined with `tag` via AND)
	 * @param ?string $search Text found, whatever its case and accents, in the name, location text or description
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
	public function index(?string $category = null, ?string $status = null, ?string $collection = null, ?string $tag = null, ?array $tags = null, ?string $search = null, ?int $minRating = null, ?int $maxDriveSeconds = null, string $sort = PlaceFilter::SORT_NAME, ?string $order = null, int $limit = 200, int $offset = 0): DataResponse {
		$errors = $this->rest->integerErrors($this->request, ['minRating', 'maxDriveSeconds', 'limit', 'offset']);
		$tagList = [];
		if ($tags !== null) {
			/** @var mixed $entry */
			foreach ($tags as $entry) {
				if (!is_string($entry)) {
					$errors['tags'] = 'must be a list of tag strings';
					break;
				}
				if (trim($entry) !== '') {
					$tagList[] = $entry;
				}
			}
		}
		$filter = new PlaceFilter($category, $status, $collection, $tag, $search, $minRating, $maxDriveSeconds, $sort, $order ?? PlaceFilter::defaultOrder($sort), $limit, $offset, $tagList);
		$errors += $filter->errors();
		if ($errors !== []) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $errors);
		}

		$page = $this->listing->list($this->currentUser->id(), $filter);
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

	/**
	 * List the visits to a place
	 *
	 * The stops of the user's trips that were at the place (`match: "confirmed"`), the latest
	 * first. `date` is the local date of the first visible photo of the stop, `null` when none
	 * has a date; those come last.
	 *
	 * @param string $id Place id
	 * @return DataResponse<Http::STATUS_OK, list<TripbookPlaceVisit>, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: The visits
	 * 404: Unknown, deleted or other user's place
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/places/{id}/visits')]
	public function visits(string $id): DataResponse {
		try {
			return new DataResponse($this->visits->of($this->currentUser->id(), $id));
		} catch (NotFound) {
			return RestEntities::notFound();
		}
	}

	/**
	 * Preview places from an uploaded GeoJSON, Google Maps Takeout (JSON/CSV/ZIP), KML/KMZ, GPX or CSV file
	 *
	 * Parses the file and compares each entry against the user's live places to flag probable
	 * duplicates without writing anything. At most 20 requests per minute and user (more gives 429).
	 *
	 * @param string $content Raw UTF-8 text (at most 5 MB) or base64-encoded ZIP/KMZ archive (at most 10 MB decoded)
	 * @param ?string $fileName Optional original filename used as a format hint
	 * @param 'utf8'|'base64' $encoding Content encoding: `utf8` for text files, `base64` for `.zip`/`.kmz` archives
	 * @return DataResponse<Http::STATUS_OK, TripbookPlaceImportPreview, array{}>|DataResponse<Http::STATUS_BAD_REQUEST, TripbookError, array{}>
	 *
	 * 200: Parsed places with duplicate flags
	 * 400: Empty, oversized, malformed or unsupported file
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/places/import/preview')]
	public function previewImport(string $content = '', ?string $fileName = null, string $encoding = 'utf8'): DataResponse {
		try {
			return new DataResponse($this->importer->preview($this->currentUser->id(), $content, $fileName, $encoding));
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		}
	}

	/**
	 * Import a batch of places
	 *
	 * Creates the selected places through EntityWriter (so sync versions and travel times update
	 * normally) and optionally links all of them to a collection and extra tags. At most 20
	 * requests per minute and user (more gives 429).
	 *
	 * @param list<array<string, mixed>> $places Places to create (at most 500)
	 * @param 'planned'|'visited' $status Default status for entries without one
	 * @param string $category Default built-in or custom category id for entries without one
	 * @param ?string $collectionId Optional collection id to add every imported place into
	 * @param list<string> $tags Optional extra tags applied to every imported place
	 * @return DataResponse<Http::STATUS_CREATED, TripbookPlaceImportResult, array{}>|DataResponse<Http::STATUS_BAD_REQUEST, TripbookError, array{}>
	 *
	 * 201: Summary of created and skipped places
	 * 400: Invalid batch parameters (empty list, >500 places, unknown category or collection)
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/places/import')]
	public function import(
		array $places = [],
		string $status = PlaceValidator::STATUS_PLANNED,
		string $category = PlaceValidator::CATEGORY_GENERAL,
		?string $collectionId = null,
		array $tags = [],
	): DataResponse {
		$rows = [];
		/** @var mixed $entry */
		foreach ($places as $entry) {
			if (!is_array($entry)) {
				return RestEntities::error(Http::STATUS_BAD_REQUEST, ['places' => 'every entry must be an object']);
			}
			/** @var array<string, mixed> $entry */
			$rows[] = $entry;
		}
		$extraTags = [];
		/** @var mixed $tag */
		foreach ($tags as $tag) {
			if (!is_string($tag)) {
				return RestEntities::error(Http::STATUS_BAD_REQUEST, ['tags' => 'must be a list of strings']);
			}
			$extraTags[] = $tag;
		}
		$cleanCollection = ($collectionId !== null && trim($collectionId) !== '') ? trim($collectionId) : null;
		try {
			return new DataResponse(
				$this->importer->import($this->currentUser->id(), $rows, $status, $category, $cleanCollection, $extraTags),
				Http::STATUS_CREATED,
			);
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		}
	}
}
