<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Exception\FileLocked;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\QuotaExceeded;
use OCA\Tripbook\Exception\TooLarge;
use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\CommonsImporter;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\PhotoService;
use OCA\Tripbook\Service\RestEntities;
use OCA\Tripbook\Service\TripPhotoCopier;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\Serializer;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * REST API for photo rows (the image itself: PhotoController). Same semantics as the places
 * API; a photo belongs to the place of the URL.
 *
 * Writable fields: position, caption, attribution and sourceUrl, sent as a JSON object
 * body. `placeId` is the one of the URL on create and cannot change afterwards. Photos
 * suggested by the autofill are imported with their content in one call.
 *
 * @psalm-import-type TripbookSyncPhoto from ResponseDefinitions
 * @psalm-import-type TripbookDeleted from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class PhotoCrudController extends OCSController {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly RestEntities $rest,
		private readonly CurrentUser $currentUser,
		private readonly PhotoRepository $photos,
		private readonly PlaceRepository $places,
		private readonly CommonsImporter $importer,
		private readonly PhotoService $photoService,
		private readonly TripPhotoCopier $copier,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List the photos of a place
	 *
	 * Live photos ordered by position, then id. As in pulls, `fileId` is null when the file
	 * is gone from Files.
	 *
	 * @param string $place Place id
	 * @return DataResponse<Http::STATUS_OK, list<TripbookSyncPhoto>, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: The photos
	 * 404: Unknown, deleted or other user's place
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/places/{place}/photos')]
	public function index(string $place): DataResponse {
		$userId = $this->currentUser->id();
		$row = $this->places->findOwned($userId, $place);
		if ($row === null || $row->deleted) {
			return RestEntities::notFound();
		}
		/** @var list<TripbookSyncPhoto> $rows photo rows have the documented shape */
		$rows = array_map($this->photoService->toArray(...), $this->photos->findLiveByPlace($userId, $place));
		return new DataResponse($rows);
	}

	/**
	 * Create a photo of a place
	 *
	 * The body is the photo's fields; `id` is optional (a lowercase UUID v7). The image is
	 * uploaded afterwards with `PUT /photos/{id}/content`. A `placeId` in the body must be the
	 * place of the URL.
	 *
	 * @param string $place Place id
	 * @return DataResponse<Http::STATUS_CREATED, TripbookSyncPhoto, array{ETag: string}>|DataResponse<Http::STATUS_CONFLICT, TripbookSyncPhoto, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 201: Created; `ETag` is its version
	 * 400: Invalid field or id, or a `placeId` that is not the place of the URL; `errors` names the fields
	 * 404: Unknown, deleted or other user's place, or the id belongs to another user
	 * 409: The id already exists; the body is the existing photo
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/places/{place}/photos')]
	public function create(string $place): DataResponse {
		/** @var mixed $bodyPlaceId */
		$bodyPlaceId = $this->request->getParams()['placeId'] ?? null;
		if ($bodyPlaceId !== null && $bodyPlaceId !== $place) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, ['placeId' => 'must be the place of the URL']);
		}
		/** @var DataResponse<Http::STATUS_CREATED, TripbookSyncPhoto, array{ETag: string}>|DataResponse<Http::STATUS_CONFLICT, TripbookSyncPhoto, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}> */
		return $this->rest->create(EntityType::Photo->value, $this->photos, $this->request, ['placeId' => $place]);
	}

	/**
	 * Import a photo from Wikimedia Commons
	 *
	 * The server downloads the image (a photo suggestion of the autofill) and adds it as the
	 * place's last photo, with `attribution` "{author}, {license}" (the license alone without an
	 * author) and `sourceUrl` the Commons page. At most 100 imports per 10 minutes and user.
	 *
	 * @param string $place Place id
	 * @param string $fullUrl The image file: an https URL on upload.wikimedia.org
	 * @param string $pageUrl The file's page on Commons
	 * @param string $author Who to credit; may be empty
	 * @param string $license License name, e.g. "CC BY-SA 4.0"
	 * @return DataResponse<Http::STATUS_CREATED, TripbookSyncPhoto, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_REQUEST_ENTITY_TOO_LARGE|Http::STATUS_BAD_GATEWAY|Http::STATUS_LOCKED|Http::STATUS_INSUFFICIENT_STORAGE, TripbookError, array{}>
	 *
	 * 201: Imported; the photo with its content, `ETag` is its version
	 * 400: The URL is not on upload.wikimedia.org, no license, an invalid page URL, or the file is not a JPEG, PNG, WebP or HEIC image
	 * 404: Unknown, deleted or other user's place
	 * 413: The file is larger than 25 MB
	 * 423: The photo's file is locked; try again later
	 * 502: Wikimedia did not deliver the file
	 * 507: The user's storage is full
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 100, period: 600)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/places/{place}/photos/import')]
	public function import(string $place, string $fullUrl = '', string $pageUrl = '', string $author = '', string $license = ''): DataResponse {
		try {
			$photo = $this->importer->import($this->currentUser->id(), $place, ['fullUrl' => $fullUrl, 'pageUrl' => $pageUrl, 'author' => $author, 'license' => $license]);
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		} catch (NotFound) {
			return RestEntities::notFound();
		} catch (TooLarge) {
			return RestEntities::error(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, ['fullUrl' => 'must be at most ' . PhotoService::MAX_BYTES . ' bytes']);
		} catch (UpstreamFailed) {
			return RestEntities::error(Http::STATUS_BAD_GATEWAY, ['fullUrl' => 'could not be downloaded']);
		} catch (QuotaExceeded|FileLocked $e) {
			return RestEntities::fileNotWritable($e);
		}
		/** @var TripbookSyncPhoto $data Serializer rows have the documented shape */
		$data = $this->photoService->toArray($photo);
		return new DataResponse($data, Http::STATUS_CREATED, ['ETag' => '"' . $photo->version . '"']);
	}

	/**
	 * Add a photo of a trip to a place
	 *
	 * The place gets a copy of the image as its last photo. The file of the trip photo stays
	 * where it is, unchanged.
	 *
	 * @param string $place Place id
	 * @param string $tripPhotoId The trip photo to copy
	 * @return DataResponse<Http::STATUS_CREATED, TripbookSyncPhoto, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_REQUEST_ENTITY_TOO_LARGE|Http::STATUS_LOCKED|Http::STATUS_INSUFFICIENT_STORAGE, TripbookError, array{}>
	 *
	 * 201: Added; the photo with its content, `ETag` is its version
	 * 400: The file is not a JPEG, PNG, WebP or HEIC image
	 * 404: Unknown, deleted or other user's place or trip photo, or the file is gone from Files
	 * 413: The file is larger than 25 MB
	 * 423: The photo's file is locked; try again later
	 * 507: The user's storage is full
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/places/{place}/photos/from-trip')]
	public function fromTrip(string $place, string $tripPhotoId = ''): DataResponse {
		try {
			$photo = $this->copier->copy($this->currentUser->id(), $place, $tripPhotoId);
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		} catch (NotFound) {
			return RestEntities::notFound();
		} catch (TooLarge) {
			return RestEntities::error(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, ['tripPhotoId' => 'must be at most ' . PhotoService::MAX_BYTES . ' bytes']);
		} catch (QuotaExceeded|FileLocked $e) {
			return RestEntities::fileNotWritable($e);
		}
		/** @var TripbookSyncPhoto $data Serializer rows have the documented shape */
		$data = $this->photoService->toArray($photo);
		return new DataResponse($data, Http::STATUS_CREATED, ['ETag' => '"' . $photo->version . '"']);
	}

	/**
	 * Update a photo
	 *
	 * Only the fields sent change. `If-Match` is required (the version last read, `"3"` or
	 * `3`); a sent field changed since then gives 412 with the current photo and nothing is
	 * applied.
	 *
	 * @param string $id Photo id
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncPhoto, array{ETag: string}>|DataResponse<Http::STATUS_PRECONDITION_FAILED, TripbookSyncPhoto, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_PRECONDITION_REQUIRED, TripbookError, array{}>
	 *
	 * 200: Updated (or nothing to change); `ETag` is the version
	 * 400: Invalid field (a different `placeId` included), or `If-Match` is not a version number
	 * 404: Unknown, deleted or other user's photo
	 * 412: A sent field changed after the `If-Match` version; the body is the current photo
	 * 428: No `If-Match` header
	 */
	#[NoAdminRequired]
	#[RequestHeader(name: 'if-match', description: 'Version of the photo the update is based on, e.g. "3"')]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/photos/{id}')]
	public function update(string $id): DataResponse {
		/** @var DataResponse<Http::STATUS_OK, TripbookSyncPhoto, array{ETag: string}>|DataResponse<Http::STATUS_PRECONDITION_FAILED, TripbookSyncPhoto, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_PRECONDITION_REQUIRED, TripbookError, array{}> */
		return $this->rest->update(EntityType::Photo->value, $this->photos, $this->request, $this->request->getHeader('if-match'), $id);
	}

	/**
	 * Delete a photo
	 *
	 * The image file goes to the Nextcloud trash bin; the photo stays as a tombstone for sync.
	 *
	 * @param string $id Photo id
	 * @return DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Deleted; `version` is the version of the deletion
	 * 404: Unknown, already deleted or other user's photo
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/photos/{id}')]
	public function destroy(string $id): DataResponse {
		/** @var DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}> */
		return $this->rest->delete(EntityType::Photo->value, $this->photos, $id);
	}
}
