<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\RestEntities;
use OCA\Tripbook\Service\TripBookings;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * REST API for per-trip lodging, transport and activity bookings with Nextcloud Files attachments.
 *
 * @psalm-import-type TripbookBooking from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class TripBookingController extends OCSController {
	private const array ALLOWED_FIELDS = [
		'kind',
		'title',
		'startDate',
		'startTime',
		'endDate',
		'endTime',
		'location',
		'provider',
		'confirmationCode',
		'url',
		'notes',
		'fileIds',
	];

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly CurrentUser $currentUser,
		private readonly TripBookings $bookings,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List bookings of a trip
	 *
	 * @param string $id Trip id
	 * @return DataResponse<Http::STATUS_OK, list<TripbookBooking>, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Bookings ordered chronologically
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/trips/{id}/bookings')]
	public function index(string $id): DataResponse {
		try {
			return new DataResponse($this->bookings->listBookings($this->currentUser->id(), $id));
		} catch (NotFound) {
			return RestEntities::notFound();
		}
	}

	/**
	 * Create a booking for a trip
	 *
	 * @param string $id Trip id
	 * @param string $kind Booking type (lodging, flight, train, car, bus, ferry, activity, other)
	 * @param string $title Title of the booking
	 * @param ?string $startDate Start / check-in / departure date (YYYY-MM-DD)
	 * @param ?string $startTime Start / check-in / departure time (HH:MM)
	 * @param ?string $endDate End / check-out / arrival date (YYYY-MM-DD)
	 * @param ?string $endTime End / check-out / arrival time (HH:MM)
	 * @param ?string $location Address, terminal or station
	 * @param ?string $provider Airline, hotel chain or agency
	 * @param ?string $confirmationCode Reservation reference / PNR
	 * @param ?string $url Booking URL (http or https)
	 * @param ?string $notes Free-text notes
	 * @param list<int> $fileIds Nextcloud Files IDs to attach (zero-copy)
	 * @return DataResponse<Http::STATUS_CREATED, TripbookBooking, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 201: Created booking
	 * 400: Invalid fields or unknown Nextcloud file id
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/trips/{id}/bookings')]
	public function create(
		string $id,
		string $kind = 'other',
		string $title = '',
		?string $startDate = null,
		?string $startTime = null,
		?string $endDate = null,
		?string $endTime = null,
		?string $location = null,
		?string $provider = null,
		?string $confirmationCode = null,
		?string $url = null,
		?string $notes = null,
		array $fileIds = [],
	): DataResponse {
		try {
			return new DataResponse(
				$this->bookings->create($this->currentUser->id(), $id, [
					'kind' => $kind,
					'title' => $title,
					'startDate' => $startDate,
					'startTime' => $startTime,
					'endDate' => $endDate,
					'endTime' => $endTime,
					'location' => $location,
					'provider' => $provider,
					'confirmationCode' => $confirmationCode,
					'url' => $url,
					'notes' => $notes,
					'fileIds' => $fileIds,
				]),
				Http::STATUS_CREATED,
			);
		} catch (NotFound) {
			return RestEntities::notFound();
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		}
	}

	/**
	 * Update a booking of a trip
	 *
	 * @param string $id Trip id
	 * @param string $bookingId Booking id
	 * @return DataResponse<Http::STATUS_OK, TripbookBooking, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Updated booking
	 * 400: Invalid fields or unknown Nextcloud file id
	 * 404: Unknown, deleted or other user's trip or booking
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/trips/{id}/bookings/{bookingId}')]
	public function update(string $id, string $bookingId): DataResponse {
		$params = $this->request->getParams();
		$fields = [];
		foreach (self::ALLOWED_FIELDS as $field) {
			if (array_key_exists($field, $params)) {
				/** @psalm-suppress MixedAssignment validated by TripBookings::validateFields */
				$fields[$field] = $params[$field];
			}
		}

		try {
			return new DataResponse($this->bookings->update($this->currentUser->id(), $id, $bookingId, $fields));
		} catch (NotFound) {
			return RestEntities::notFound();
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		}
	}

	/**
	 * Delete a booking from a trip (attached Nextcloud Files stay untouched)
	 *
	 * @param string $id Trip id
	 * @param string $bookingId Booking id
	 * @return DataResponse<Http::STATUS_OK, array{id: string}, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Booking deleted
	 * 404: Unknown, deleted or other user's trip or booking
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/trips/{id}/bookings/{bookingId}')]
	public function destroy(string $id, string $bookingId): DataResponse {
		try {
			$this->bookings->delete($this->currentUser->id(), $id, $bookingId);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
		return new DataResponse(['id' => $bookingId]);
	}
}
