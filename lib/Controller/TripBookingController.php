<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Exception\FileLocked;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\QuotaExceeded;
use OCA\Tripbook\Exception\TooLarge;
use OCA\Tripbook\Exception\UnreadableStream;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\BoundedStream;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\PhotoService;
use OCA\Tripbook\Service\RestEntities;
use OCA\Tripbook\Service\TripBookings;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\FileDisplayResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * REST API for per-trip lodging, transport and activity bookings with Nextcloud Files attachments.
 *
 * All writes go through EntityWriter so changes are versioned and visible in `/sync/pull`.
 * `startTime` and `endTime` are local times of their respective departure/check-in and
 * arrival/check-out locations. For `flight` and `ferry`, `endDate` may be up to one day before
 * `startDate` (International Date Line crossings).
 *
 * Limits: `title` 1..200 chars, `location` / `endLocation` 255 chars, `provider` /
 * `confirmationCode` 120 chars, `url` 2048 chars (http/https), `notes` 10000 chars, up to 20
 * attachments per booking, 200 bookings per trip, and 25 MB per uploaded attachment.
 *
 * @psalm-import-type TripbookBooking from ResponseDefinitions
 * @psalm-import-type TripbookDeleted from ResponseDefinitions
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
		'endLocation',
		'provider',
		'confirmationCode',
		'url',
		'notes',
		'fileIds',
		'position',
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
	 * @param string $title Title of the booking (1..200 characters)
	 * @param ?string $startDate Start / check-in / departure date (YYYY-MM-DD)
	 * @param ?string $startTime Local start / check-in / departure time (HH:MM, 24-hour)
	 * @param ?string $endDate End / check-out / arrival date (YYYY-MM-DD; up to 1 day before startDate for flight/ferry)
	 * @param ?string $endTime Local end / check-out / arrival time (HH:MM, 24-hour)
	 * @param ?string $location Address, terminal, station or departure location (max 255 characters)
	 * @param ?string $endLocation Arrival or drop-off location (max 255 characters)
	 * @param ?string $provider Airline, hotel chain or agency (max 120 characters)
	 * @param ?string $confirmationCode Reservation reference / PNR (max 120 characters)
	 * @param ?string $url Booking URL (http or https, max 2048 characters)
	 * @param ?string $notes Free-text notes (max 10000 characters)
	 * @param list<int> $fileIds Nextcloud Files IDs to attach (zero-copy, max 20)
	 * @param ?int $position Optional manual position (>= 0)
	 * @return DataResponse<Http::STATUS_CREATED, TripbookBooking, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 201: Created booking; `ETag` is its sync version
	 * 400: Invalid fields, unknown Nextcloud file id or 200-booking per-trip limit exceeded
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
		?string $endLocation = null,
		?string $provider = null,
		?string $confirmationCode = null,
		?string $url = null,
		?string $notes = null,
		array $fileIds = [],
		?int $position = null,
	): DataResponse {
		try {
			$booking = $this->bookings->create($this->currentUser->id(), $id, [
				'kind' => $kind,
				'title' => $title,
				'startDate' => $startDate,
				'startTime' => $startTime,
				'endDate' => $endDate,
				'endTime' => $endTime,
				'location' => $location,
				'endLocation' => $endLocation,
				'provider' => $provider,
				'confirmationCode' => $confirmationCode,
				'url' => $url,
				'notes' => $notes,
				'fileIds' => $fileIds,
				'position' => $position,
			]);
			return new DataResponse($booking, Http::STATUS_CREATED, ['ETag' => '"' . $booking['version'] . '"']);
		} catch (NotFound) {
			return RestEntities::notFound();
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		}
	}

	/**
	 * Update a booking of a trip
	 *
	 * Writable fields: `kind`, `title`, `startDate`, `startTime`, `endDate`, `endTime`,
	 * `location`, `endLocation`, `provider`, `confirmationCode`, `url`, `notes`, `fileIds`,
	 * `position`.
	 *
	 * @param string $id Trip id
	 * @param string $bookingId Booking id
	 * @return DataResponse<Http::STATUS_OK, TripbookBooking, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Updated booking; `ETag` is its sync version
	 * 400: Invalid fields or unknown newly added Nextcloud file id
	 * 404: Unknown, deleted or other user's trip or booking
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/trips/{id}/bookings/{bookingId}')]
	public function update(string $id, string $bookingId): DataResponse {
		$params = $this->request->getParams();
		$fields = [];
		foreach (self::ALLOWED_FIELDS as $field) {
			if (array_key_exists($field, $params)) {
				/** @psalm-suppress MixedAssignment validated by BookingValidator */
				$fields[$field] = $params[$field];
			}
		}

		try {
			$booking = $this->bookings->update($this->currentUser->id(), $id, $bookingId, $fields);
			return new DataResponse($booking, Http::STATUS_OK, ['ETag' => '"' . $booking['version'] . '"']);
		} catch (NotFound) {
			return RestEntities::notFound();
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		}
	}

	/**
	 * Delete a booking from a trip (soft-deleted tombstone; attached Nextcloud Files stay untouched)
	 *
	 * @param string $id Trip id
	 * @param string $bookingId Booking id
	 * @return DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Booking deleted; `version` is the deletion version
	 * 404: Unknown, deleted or other user's trip or booking
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/trips/{id}/bookings/{bookingId}')]
	public function destroy(string $id, string $bookingId): DataResponse {
		try {
			$version = $this->bookings->delete($this->currentUser->id(), $id, $bookingId);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
		return new DataResponse(['id' => $bookingId, 'version' => $version]);
	}

	/**
	 * Download a Nextcloud File attached to a booking
	 *
	 * Streams the file with `Content-Type`, `Content-Length`, `ETag`, `Content-Disposition:
	 * attachment` and `X-Content-Type-Options: nosniff`. Supports conditional `If-None-Match`
	 * returning `304 Not Modified`.
	 *
	 * @param string $id Trip id
	 * @param string $bookingId Booking id
	 * @param int $fileId Nextcloud file id attached to the booking
	 * @return FileDisplayResponse<Http::STATUS_OK, array{Content-Type: string, X-Content-Type-Options: string}>|Response<Http::STATUS_NOT_MODIFIED, array{ETag: string}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Attachment bytes
	 * 304: Not modified (ETag matches If-None-Match)
	 * 404: Unknown trip, booking, unlinked fileId or file missing in Files (OCS JSON)
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequestHeader(name: 'if-none-match', description: 'Cached attachment ETag for conditional GET')]
	#[ApiRoute(verb: 'GET', url: '/api/v1/trips/{id}/bookings/{bookingId}/attachments/{fileId}')]
	public function downloadAttachment(string $id, string $bookingId, int $fileId): FileDisplayResponse|Response|DataResponse {
		try {
			$file = $this->bookings->findAttachmentFile($this->currentUser->id(), $id, $bookingId, $fileId);
		} catch (NotFound) {
			return RestEntities::notFound();
		}

		$etag = $file->getEtag();
		if ($etag !== '' && self::etagMatches($this->request->getHeader('if-none-match'), $etag)) {
			/** @var Response<Http::STATUS_NOT_MODIFIED, array{ETag: string}> $notModified */
			$notModified = new Response();
			$notModified->setStatus(Http::STATUS_NOT_MODIFIED);
			$notModified->addHeader('ETag', '"' . $etag . '"');
			return $notModified;
		}

		$response = new FileDisplayResponse($file, Http::STATUS_OK, [
			'Content-Type' => $file->getMimetype(),
			'X-Content-Type-Options' => 'nosniff',
		]);
		$response->addHeader('Content-Disposition', self::attachmentDisposition($file->getName()));
		return $response;
	}

	/**
	 * Upload raw attachment bytes, store them in Nextcloud Files and link them to the booking
	 *
	 * The raw request body is the file content (at most 25 MB; send a binary `Content-Type`
	 * such as `application/pdf` or `application/octet-stream`, not `application/json` or form
	 * data). Stored under `<photo_folder>/bookings/<bookingId>/<name>`. Repeating the same
	 * upload (same name and SHA-256) is idempotent and does not duplicate the file.
	 *
	 * @param string $id Trip id
	 * @param string $bookingId Booking id
	 * @param string $name File name (1..200 characters, e.g. boarding-pass.pdf)
	 * @return DataResponse<Http::STATUS_OK, TripbookBooking, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_REQUEST_ENTITY_TOO_LARGE|Http::STATUS_LOCKED|Http::STATUS_INSUFFICIENT_STORAGE, TripbookError, array{}>
	 *
	 * 200: Stored and linked; returns the updated booking and `ETag`
	 * 400: Missing/invalid name, empty/unreadable body, or 20-attachment limit reached
	 * 404: Unknown, deleted or other user's trip or booking
	 * 413: Body larger than 25 MB
	 * 423: Target file is locked; try again later
	 * 507: The user's storage is full
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 200, period: 600)]
	#[RequestHeader(name: 'content-length', description: 'Size of the body in bytes, at most 26214400')]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/trips/{id}/bookings/{bookingId}/attachments')]
	public function uploadAttachment(string $id, string $bookingId, string $name = ''): DataResponse {
		$trimmedName = trim($name);
		if ($trimmedName === '' || mb_strlen($trimmedName) > 200) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, ['name' => 'must be between 1 and 200 characters']);
		}

		$length = $this->request->getHeader('content-length');
		if ($length !== '' && (int)$length > PhotoService::MAX_BYTES) {
			return RestEntities::error(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, ['body' => 'must be at most ' . PhotoService::MAX_BYTES . ' bytes']);
		}

		/** @psalm-suppress NoInterfaceProperties IRequest documents it: @property-read array|resource $put */
		$body = $this->request->put;
		if (!is_resource($body)) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, ['body' => 'must be the attachment bytes']);
		}

		try {
			$content = BoundedStream::copy($body, PhotoService::MAX_BYTES);
		} catch (TooLarge) {
			return RestEntities::error(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, ['body' => 'must be at most ' . PhotoService::MAX_BYTES . ' bytes']);
		} catch (UnreadableStream) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, ['body' => 'must be readable']);
		}

		try {
			if (BoundedStream::size($content) === 0) {
				return RestEntities::error(Http::STATUS_BAD_REQUEST, ['body' => 'must not be empty']);
			}
			$ctx = hash_init('sha256');
			hash_update_stream($ctx, $content);
			$sha256 = hash_final($ctx);
			rewind($content);

			$booking = $this->bookings->uploadAttachment(
				$this->currentUser->id(),
				$id,
				$bookingId,
				$trimmedName,
				$content,
				$sha256,
			);
			return new DataResponse($booking, Http::STATUS_OK, ['ETag' => '"' . $booking['version'] . '"']);
		} catch (NotFound) {
			return RestEntities::notFound();
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		} catch (QuotaExceeded|FileLocked $e) {
			return RestEntities::fileNotWritable($e);
		} finally {
			/** @psalm-suppress RedundantCondition psalm cannot know whether Files closed the stream */
			if (is_resource($content)) {
				fclose($content);
			}
		}
	}

	private static function etagMatches(string $ifNoneMatch, string $etag): bool {
		$header = trim($ifNoneMatch);
		if ($header === '') {
			return false;
		}
		if ($header === '*') {
			return true;
		}
		foreach (explode(',', $header) as $candidate) {
			$token = trim($candidate);
			if (str_starts_with($token, 'W/')) {
				$token = trim(substr($token, 2));
			}
			$token = trim($token, '"');
			if ($token !== '' && hash_equals($etag, $token)) {
				return true;
			}
		}
		return false;
	}

	private static function attachmentDisposition(string $fileName): string {
		$clean = str_replace(["\r", "\n", "\0"], '', $fileName);
		$ascii = (string)preg_replace('/[^\x20-\x7E]/', '_', $clean);
		$ascii = str_replace(['"', '\\'], '_', $ascii);
		if ($ascii === '') {
			$ascii = 'attachment';
		}
		return 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($clean);
	}
}
