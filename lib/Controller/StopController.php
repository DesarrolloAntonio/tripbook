<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\RestEntities;
use OCA\Tripbook\Service\StopVisits;
use OCA\Tripbook\Service\TripDetails;
use OCA\Tripbook\Service\TripStops;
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
 * REST API for the stops of a trip: rename one, delete it, merge it into another or split it.
 * The server makes them when photos are imported (see POST /trips/{id}/stops/group).
 *
 * @psalm-import-type TripbookSyncStop from ResponseDefinitions
 * @psalm-import-type TripbookTripDetails from ResponseDefinitions
 * @psalm-import-type TripbookStopPlace from ResponseDefinitions
 * @psalm-import-type TripbookSyncPlace from ResponseDefinitions
 * @psalm-import-type TripbookDeleted from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class StopController extends OCSController {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly RestEntities $rest,
		private readonly CurrentUser $currentUser,
		private readonly StopRepository $stops,
		private readonly TripStops $tripStops,
		private readonly TripDetails $details,
		private readonly StopVisits $visits,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Update a stop
	 *
	 * Writable fields: `name`, `placeId`, `match`, `note`, `date`, `latitude`, `longitude` and `position`. `If-Match` is required (the version last read).
	 *
	 * @param string $id Stop id
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncStop, array{ETag: string}>|DataResponse<Http::STATUS_PRECONDITION_FAILED, TripbookSyncStop, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_PRECONDITION_REQUIRED, TripbookError, array{}>
	 *
	 * 200: Updated; `ETag` is the new version
	 * 400: Invalid name, another field, or `If-Match` is not a version number
	 * 404: Unknown, deleted or other user's stop
	 * 412: `name` changed after the `If-Match` version; the body is the current stop
	 * 428: No `If-Match` header
	 */
	#[NoAdminRequired]
	#[RequestHeader(name: 'if-match', description: 'Version of the stop the update is based on, e.g. "3"')]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/stops/{id}')]
	public function update(string $id): DataResponse {
		/** @var DataResponse<Http::STATUS_OK, TripbookSyncStop, array{ETag: string}>|DataResponse<Http::STATUS_PRECONDITION_FAILED, TripbookSyncStop, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_PRECONDITION_REQUIRED, TripbookError, array{}> */
		return $this->rest->update(EntityType::Stop->value, $this->stops, $this->request, $this->request->getHeader('if-match'), $id);
	}

	/**
	 * Delete a stop
	 *
	 * Its photos stay in the trip, without a stop.
	 *
	 * @param string $id Stop id
	 * @return DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Deleted; `version` is the version of the deletion
	 * 404: Unknown, already deleted or other user's stop
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/stops/{id}')]
	public function destroy(string $id): DataResponse {
		/** @var DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}> */
		return $this->rest->delete(EntityType::Stop->value, $this->stops, $id);
	}

	/**
	 * Merge a stop into another
	 *
	 * The photos of the stop move to the other stop of the same trip, and the stop is deleted.
	 *
	 * @param string $id Stop id
	 * @param string $intoId The stop that takes the photos
	 * @return DataResponse<Http::STATUS_OK, TripbookTripDetails, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: The trip after the merge
	 * 400: `intoId` is the same stop, or a stop of another trip
	 * 404: One of the stops is unknown, deleted or of another user
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/stops/{id}/merge')]
	public function merge(string $id, string $intoId): DataResponse {
		return $this->changed(fn (string $userId): string => $this->tripStops->merge($userId, $id, $intoId));
	}

	/**
	 * Split a stop
	 *
	 * The photo and those of the stop taken after it start a new stop, without a name yet.
	 *
	 * @param string $id Stop id
	 * @param string $fromPhotoId The first photo of the new stop
	 * @return DataResponse<Http::STATUS_OK, TripbookTripDetails, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: The trip after the split
	 * 400: `fromPhotoId` is not a photo of the stop, or it is its first one
	 * 404: Unknown, deleted or other user's stop
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/stops/{id}/split')]
	public function split(string $id, string $fromPhotoId): DataResponse {
		return $this->changed(fn (string $userId): string => $this->tripStops->split($userId, $id, $fromPhotoId));
	}

	/**
	 * Confirm the place of a stop
	 *
	 * The stop was at the place: the stop gets `placeId` and `match: "confirmed"`, and the
	 * place becomes `visited` if it was not. Both happen or neither does.
	 *
	 * @param string $id Stop id
	 * @param string $placeId The place the stop was at
	 * @return DataResponse<Http::STATUS_OK, TripbookStopPlace, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: The stop and the place as they are now
	 * 404: The stop or the place is unknown, deleted or of another user
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/stops/{id}/place')]
	public function place(string $id, string $placeId): DataResponse {
		try {
			$visit = $this->visits->confirm($this->currentUser->id(), $id, $placeId);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
		/** @var TripbookSyncStop $stop Serializer rows have the documented shape */
		$stop = Serializer::toArray($visit['stop']);
		/** @var TripbookSyncPlace $place Serializer rows have the documented shape */
		$place = Serializer::toArray($visit['place']);
		return new DataResponse(['stop' => $stop, 'place' => $place]);
	}

	/**
	 * @param \Closure(string): string $change gets the user id, returns the id of the trip it changed
	 * @return DataResponse<Http::STATUS_OK, TripbookTripDetails, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 */
	private function changed(\Closure $change): DataResponse {
		$userId = $this->currentUser->id();
		try {
			$details = $this->details->of($userId, $change($userId));
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
		return $details === null ? RestEntities::notFound() : new DataResponse($details);
	}
}
