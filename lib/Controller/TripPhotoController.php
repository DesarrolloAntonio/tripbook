<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\RestEntities;
use OCA\Tripbook\Service\TripPhotos;
use OCA\Tripbook\Sync\EntityType;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\FileDisplayResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * REST API for the photos of a trip: hide one, move it to another stop, remove it from the
 * trip, or get its preview.
 * They are added with POST /trips/{id}/photos; their files are never changed.
 *
 * @psalm-import-type TripbookSyncTripPhoto from ResponseDefinitions
 * @psalm-import-type TripbookDeleted from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class TripPhotoController extends OCSController {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly RestEntities $rest,
		private readonly CurrentUser $currentUser,
		private readonly TripPhotoRepository $tripPhotoRepository,
		private readonly TripPhotos $tripPhotos,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Update a trip photo
	 *
	 * `hidden` (a hidden photo stays in the trip but is not shown) and `stopId` (the stop of the
	 * trip it belongs to, or null) can change. `If-Match` is required (the version last read).
	 *
	 * @param string $id Trip photo id
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncTripPhoto, array{ETag: string}>|DataResponse<Http::STATUS_PRECONDITION_FAILED, TripbookSyncTripPhoto, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_PRECONDITION_REQUIRED, TripbookError, array{}>
	 *
	 * 200: Updated (or nothing to change); `ETag` is the version
	 * 400: Another field, a stop that is not one of the trip, or `If-Match` is not a version number
	 * 404: Unknown, deleted or other user's trip photo
	 * 412: The field changed after the `If-Match` version; the body is the current photo
	 * 428: No `If-Match` header
	 */
	#[NoAdminRequired]
	#[RequestHeader(name: 'if-match', description: 'Version of the trip photo the update is based on, e.g. "3"')]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/trip-photos/{id}')]
	public function update(string $id): DataResponse {
		/** @var DataResponse<Http::STATUS_OK, TripbookSyncTripPhoto, array{ETag: string}>|DataResponse<Http::STATUS_PRECONDITION_FAILED, TripbookSyncTripPhoto, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_PRECONDITION_REQUIRED, TripbookError, array{}> */
		return $this->rest->update(EntityType::TripPhoto->value, $this->tripPhotoRepository, $this->request, $this->request->getHeader('if-match'), $id);
	}

	/**
	 * Remove a photo from its trip
	 *
	 * The file stays in Files.
	 *
	 * @param string $id Trip photo id
	 * @return DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Removed; `version` is the version of the deletion
	 * 404: Unknown, already deleted or other user's trip photo
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/trip-photos/{id}')]
	public function destroy(string $id): DataResponse {
		/** @var DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}> */
		return $this->rest->delete(EntityType::TripPhoto->value, $this->tripPhotoRepository, $id);
	}

	/**
	 * Get a preview of a trip photo
	 *
	 * The image is scaled to fit in x by y pixels, keeping its aspect ratio. Nextcloud rounds
	 * the requested size up to a power of four (at least 64), so the image can be larger.
	 *
	 * @param string $id Trip photo id
	 * @param int<1, 2048> $x Maximum width
	 * @param int<1, 2048> $y Maximum height
	 * @param int<0, 1> $crop Crop to fill x by y (1) instead of keeping aspect ratio (0)
	 * @return FileDisplayResponse<Http::STATUS_OK, array{Content-Type: string}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: The preview image
	 * 404: Unknown, deleted or other user's trip photo, file deleted in Files, or no preview available
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/trip-photos/{id}/preview')]
	public function preview(string $id, int $x = 512, int $y = 512, int $crop = 0): FileDisplayResponse|DataResponse {
		// NoCSRFRequired: the web UI shows the preview in an <img>, which cannot send the
		// OCS-APIRequest header; this is a read-only GET of the user's own photo.
		try {
			$preview = $this->tripPhotos->preview($this->currentUser->id(), $id, $x, $y, $crop === 1);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
		return new FileDisplayResponse($preview, Http::STATUS_OK, ['Content-Type' => $preview->getMimeType()]);
	}
}
