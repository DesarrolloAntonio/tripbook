<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Db\StopRepository;
use OCA\Tripbook\Db\TripBookingRepository;
use OCA\Tripbook\Db\TripPhotoRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Db\TripShareRepository;
use OCA\Tripbook\Exception\FileLocked;
use OCA\Tripbook\Exception\ImmichForbidden;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\QuotaExceeded;
use OCA\Tripbook\Exception\TooLarge;
use OCA\Tripbook\Exception\UnreadableStream;
use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\BoundedStream;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\GpxExporter;
use OCA\Tripbook\Service\GpxImporter;
use OCA\Tripbook\Service\IcsExporter;
use OCA\Tripbook\Service\PhotoFiles;
use OCA\Tripbook\Service\PhotoService;
use OCA\Tripbook\Service\RestEntities;
use OCA\Tripbook\Service\StopNames;
use OCA\Tripbook\Service\StopPositions;
use OCA\Tripbook\Service\StopVisits;
use OCA\Tripbook\Service\TripDetails;
use OCA\Tripbook\Service\TripImmichSync;
use OCA\Tripbook\Service\TripPhotoImporter;
use OCA\Tripbook\Service\TripPlaces;
use OCA\Tripbook\Service\TripRoute;
use OCA\Tripbook\Service\TripsOverviewMap;
use OCA\Tripbook\Service\TripStats;
use OCA\Tripbook\Service\TripStops;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\Serializer;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\L10N\IFactory;

/**
 * REST API for trips and for adding photos to them. Same semantics as the places API.
 *
 * Writable fields: name (required on create), startDate, endDate, notes, dayNotes and coverPhotoId, sent
 * as a JSON object body. The photos of a trip are files of the user's Files, added with
 * POST /trips/{id}/photos; see TripPhotoController for changing them.
 *
 * @psalm-import-type TripbookSyncTrip from ResponseDefinitions
 * @psalm-import-type TripbookSyncTripPhoto from ResponseDefinitions
 * @psalm-import-type TripbookTrip from ResponseDefinitions
 * @psalm-import-type TripbookTripDetails from ResponseDefinitions
 * @psalm-import-type TripbookSyncStop from ResponseDefinitions
 * @psalm-import-type TripbookSyncPlace from ResponseDefinitions
 * @psalm-import-type TripbookCreatedStop from ResponseDefinitions
 * @psalm-import-type TripbookStopNaming from ResponseDefinitions
 * @psalm-import-type TripbookTripRoute from ResponseDefinitions
 * @psalm-import-type TripbookTripPlaces from ResponseDefinitions
 * @psalm-import-type TripbookTripImport from ResponseDefinitions
 * @psalm-import-type TripbookTripPhotoFile from ResponseDefinitions
 * @psalm-import-type TripbookTripPhotosMarkedSynced from ResponseDefinitions
 * @psalm-import-type TripbookTripFolderSync from ResponseDefinitions
 * @psalm-import-type TripbookTripImmichSync from ResponseDefinitions
 * @psalm-import-type TripbookTripPhotoRefresh from ResponseDefinitions
 * @psalm-import-type TripbookTripGpxPreview from ResponseDefinitions
 * @psalm-import-type TripbookTripGpxImport from ResponseDefinitions
 * @psalm-import-type TripbookTripsMapEntry from ResponseDefinitions
 * @psalm-import-type TripbookTripsStats from ResponseDefinitions
 * @psalm-import-type TripbookDeleted from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class TripController extends OCSController {
	/** A few, so that a call answers in seconds at the pace of the public geocoding service. */
	private const int STOPS_NAMED_PER_CALL = 5;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly RestEntities $rest,
		private readonly CurrentUser $currentUser,
		private readonly TripRepository $trips,
		private readonly TripPhotoRepository $tripPhotoRepository,
		private readonly StopRepository $stops,
		private readonly PlaceRepository $places,
		private readonly TripBookingRepository $bookings,
		private readonly TripShareRepository $shares,
		private readonly TripDetails $details,
		private readonly TripStops $tripStops,
		private readonly StopVisits $stopVisits,
		private readonly StopNames $stopNames,
		private readonly TripRoute $tripRoute,
		private readonly TripsOverviewMap $overviewMap,
		private readonly TripStats $tripStats,
		private readonly TripPlaces $tripPlaces,
		private readonly IFactory $l10nFactory,
		private readonly TripPhotoImporter $importer,
		private readonly TripImmichSync $immichSync,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List trips
	 *
	 * Live trips of the user, the latest created first, with summary counts of visible photos,
	 * live stops, the first visible photo id, capture date span, and whether a public share exists.
	 *
	 * @return DataResponse<Http::STATUS_OK, list<TripbookTrip>, array{}>
	 *
	 * 200: The trips
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/trips')]
	public function index(): DataResponse {
		$userId = $this->currentUser->id();
		$summaries = $this->tripPhotoRepository->summaries($userId);
		$stopCounts = $this->stops->countsByTrip($userId);
		$sharedTrips = $this->shares->sharedTripIds($userId);
		$rows = [];
		foreach (array_reverse($this->trips->findAllLive($userId)) as $trip) {
			$rows[] = [
				...Serializer::toArray($trip),
				...($summaries[$trip->id] ?? ['photoCount' => 0, 'firstTakenAt' => null, 'lastTakenAt' => null, 'firstPhotoId' => null]),
				'stopCount' => $stopCounts[$trip->id] ?? 0,
				'shared' => isset($sharedTrips[$trip->id]),
			];
		}
		/** @var list<TripbookTrip> $rows Serializer rows have the documented shape */
		return new DataResponse($rows);
	}

	/**
	 * Ordered stop coordinates of every live trip of the user
	 *
	 * Used by the all-trips map overview; trips without located stops are omitted.
	 *
	 * @return DataResponse<Http::STATUS_OK, list<TripbookTripsMapEntry>, array{}>
	 *
	 * 200: Trips with their ordered located stop coordinates
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/trips/map')]
	public function overviewMap(): DataResponse {
		return new DataResponse($this->overviewMap->of($this->currentUser->id()));
	}

	/**
	 * Travel statistics across all live trips of the user
	 *
	 * Per-trip duration, route distance (cached road distance or great-circle fallback), stops,
	 * visible photos, linked places, and total visited places in the user's library.
	 *
	 * @return DataResponse<Http::STATUS_OK, TripbookTripsStats, array{}>
	 *
	 * 200: Travel statistics
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/trips/stats')]
	public function stats(): DataResponse {
		return new DataResponse($this->tripStats->of($this->currentUser->id()));
	}

	/**
	 * Get a trip with its stops and its photos
	 *
	 * The photos are the live ones, hidden ones included (`hidden: true`), in the order they were
	 * taken; photos without a date come last. The stops are the live ones, by id.
	 *
	 * @param string $id Trip id
	 * @return DataResponse<Http::STATUS_OK, TripbookTripDetails, array{ETag: string}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: The trip; `ETag` is its version
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/trips/{id}')]
	public function show(string $id): DataResponse {
		$details = $this->details->of($this->currentUser->id(), $id);
		return $details === null ? RestEntities::notFound() : new DataResponse($details, Http::STATUS_OK, ['ETag' => '"' . $details['version'] . '"']);
	}

	/**
	 * Create a trip
	 *
	 * The body is the trip's fields; `id` is optional (a lowercase UUID v7).
	 *
	 * @return DataResponse<Http::STATUS_CREATED, TripbookSyncTrip, array{ETag: string}>|DataResponse<Http::STATUS_CONFLICT, TripbookSyncTrip, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 201: Created; `ETag` is its version
	 * 400: Invalid field or id; `errors` names the fields
	 * 404: The id belongs to another user
	 * 409: The id already exists; the body is the existing trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/trips')]
	public function create(): DataResponse {
		/** @var DataResponse<Http::STATUS_CREATED, TripbookSyncTrip, array{ETag: string}>|DataResponse<Http::STATUS_CONFLICT, TripbookSyncTrip, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}> */
		return $this->rest->create(EntityType::Trip->value, $this->trips, $this->request);
	}

	/**
	 * Update a trip
	 *
	 * Only the fields sent change. `If-Match` is required (the version last read, `"3"` or
	 * `3`); a sent field changed since then gives 412 with the current trip and nothing is
	 * applied.
	 *
	 * @param string $id Trip id
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncTrip, array{ETag: string}>|DataResponse<Http::STATUS_PRECONDITION_FAILED, TripbookSyncTrip, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_PRECONDITION_REQUIRED, TripbookError, array{}>
	 *
	 * 200: Updated (or nothing to change); `ETag` is the version
	 * 400: Invalid field, or `If-Match` is not a version number
	 * 404: Unknown, deleted or other user's trip
	 * 412: A sent field changed after the `If-Match` version; the body is the current trip
	 * 428: No `If-Match` header
	 */
	#[NoAdminRequired]
	#[RequestHeader(name: 'if-match', description: 'Version of the trip the update is based on, e.g. "3"')]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/trips/{id}')]
	public function update(string $id): DataResponse {
		/** @var DataResponse<Http::STATUS_OK, TripbookSyncTrip, array{ETag: string}>|DataResponse<Http::STATUS_PRECONDITION_FAILED, TripbookSyncTrip, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_PRECONDITION_REQUIRED, TripbookError, array{}> */
		return $this->rest->update(EntityType::Trip->value, $this->trips, $this->request, $this->request->getHeader('if-match'), $id);
	}

	/**
	 * Delete a trip
	 *
	 * Also deletes its photos from the trip; the files stay in Files.
	 *
	 * @param string $id Trip id
	 * @return DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Deleted; `version` is the version of the deletion
	 * 404: Unknown, already deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/trips/{id}')]
	public function destroy(string $id): DataResponse {
		/** @var DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}> */
		return $this->rest->delete(EntityType::Trip->value, $this->trips, $id);
	}

	/**
	 * Add photos to a trip
	 *
	 * Choose one source: Nextcloud Photos album files (`fileIds`, with optional `album`), a
	 * Nextcloud Files folder (`folderId`), an Immich album (`immichAlbumId`), or an Immich
	 * calendar date range (`immichFrom` and `immichTo`, YYYY-MM-DD). Files and Immich assets are
	 * referenced, never copied. Items the trip already has are left alone, and hidden ones are
	 * shown again unless `onlyNew` is true. At most 30 requests per minute and user (more gives 429).
	 *
	 * @param string $id Trip id
	 * @param ?list<int> $fileIds Files to add, at most 2000
	 * @param ?string $album Name of the Photos album the files come from
	 * @param ?int $folderId Folder whose images (subfolders included) to add
	 * @param ?string $immichAlbumId Immich album UUID whose images to reference
	 * @param ?string $immichFrom Inclusive start date YYYY-MM-DD for an Immich date-range import
	 * @param ?string $immichTo Inclusive end date YYYY-MM-DD for an Immich date-range import
	 * @param bool $onlyNew When true, hidden photos already in the trip stay hidden
	 * @param ?string $stopId Optional live stop id of this trip to assign `fileIds` to directly
	 * @return DataResponse<Http::STATUS_OK, TripbookTripImport, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_BAD_GATEWAY, TripbookError, array{}>
	 *
	 * 200: Imported; the counts and the trip after the import
	 * 400: Missing or ambiguous photo source, invalid date range, invalid stopId, Immich not connected, or too many files
	 * 404: Unknown, deleted or other user's trip, folder, or Immich album
	 * 502: Immich did not answer
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/trips/{id}/photos')]
	public function importPhotos(
		string $id,
		?array $fileIds = null,
		?string $album = null,
		?int $folderId = null,
		?string $immichAlbumId = null,
		?string $immichFrom = null,
		?string $immichTo = null,
		bool $onlyNew = false,
		?string $stopId = null,
	): DataResponse {
		$hasImmichRange = $immichFrom !== null || $immichTo !== null;
		$sources = (int)($fileIds !== null) + (int)($folderId !== null) + (int)($immichAlbumId !== null) + (int)$hasImmichRange;
		if ($sources !== 1) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, ['fileIds' => 'send exactly one of fileIds, folderId, immichAlbumId, or immichFrom+immichTo']);
		}
		if ($hasImmichRange && ($immichFrom === null || $immichTo === null)) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, ['immichFrom' => 'send both immichFrom and immichTo']);
		}
		if ($stopId !== null && $fileIds === null) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, ['stopId' => 'can only be used with fileIds']);
		}
		$userId = $this->currentUser->id();
		try {
			if ($fileIds !== null) {
				$result = $this->importer->importFiles($userId, $id, array_map(intval(...), $fileIds), $album, $onlyNew, $stopId);
			} elseif ($folderId !== null) {
				$result = $this->importer->importFolder($userId, $id, $folderId, $onlyNew);
			} elseif ($immichAlbumId !== null) {
				$result = $this->importer->importImmichAlbum($userId, $id, $immichAlbumId, $onlyNew);
			} else {
				$result = $this->importer->importImmichDateRange($userId, $id, (string)$immichFrom, (string)$immichTo, $onlyNew);
			}
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		} catch (NotFound) {
			return RestEntities::notFound();
		} catch (UpstreamFailed) {
			return RestEntities::error(Http::STATUS_BAD_GATEWAY, ['immich' => 'Could not reach Immich']);
		}
		$trip = $this->trips->findOwned($userId, $id);
		if ($trip === null) {
			return RestEntities::notFound();
		}
		/** @var TripbookSyncTrip $row Serializer rows have the documented shape */
		$row = Serializer::toArray($trip);
		return new DataResponse(['added' => $result->added, 'restored' => $result->restored, 'skipped' => $result->skipped, 'trip' => $row]);
	}

	/**
	 * Upload a photo directly to a trip (or a specific stop)
	 *
	 * Accepts raw image bytes (JPEG, PNG, WebP or HEIC, at most 25 MB), stores the file
	 * idempotently under `<photo_folder>/trips/<tripId>/`, reads EXIF capture date and
	 * coordinates, and links it to the trip (or directly to `stopId` when provided).
	 *
	 * @param string $id Trip id
	 * @param string $name Original file name (query parameter)
	 * @param ?string $stopId Optional live stop id of this trip to assign the uploaded photo to
	 * @return DataResponse<Http::STATUS_CREATED, TripbookSyncTripPhoto, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_REQUEST_ENTITY_TOO_LARGE|Http::STATUS_UNSUPPORTED_MEDIA_TYPE|Http::STATUS_LOCKED|Http::STATUS_INSUFFICIENT_STORAGE, TripbookError, array{}>
	 *
	 * 201: Stored and linked; returns the TripPhoto row and `ETag`
	 * 400: Missing/invalid name, empty/unreadable body, or invalid stopId
	 * 404: Unknown, deleted or other user's trip
	 * 413: Body larger than 25 MB
	 * 415: Body is not a JPEG, PNG, WebP or HEIC image
	 * 423: Target file is locked; try again later
	 * 507: The user's storage is full
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 200, period: 600)]
	#[RequestHeader(name: 'content-length', description: 'Size of the body in bytes, at most 26214400')]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/trips/{id}/photos/upload')]
	public function uploadPhoto(string $id, string $name = '', ?string $stopId = null): DataResponse {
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
			return RestEntities::error(Http::STATUS_BAD_REQUEST, ['body' => 'must be the image bytes']);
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
			$mime = PhotoFiles::typeOf($content);
			if ($mime === null) {
				return RestEntities::error(Http::STATUS_UNSUPPORTED_MEDIA_TYPE, ['body' => 'must be a JPEG, PNG, WebP or HEIC image']);
			}
			$ctx = hash_init('sha256');
			hash_update_stream($ctx, $content);
			$sha256 = hash_final($ctx);
			rewind($content);

			$targetStop = $stopId !== null && trim($stopId) !== '' ? trim($stopId) : null;
			/** @var TripbookSyncTripPhoto $photo */
			$photo = $this->importer->uploadPhoto(
				$this->currentUser->id(),
				$id,
				$trimmedName,
				$mime,
				$content,
				$sha256,
				$targetStop,
			);
			return new DataResponse($photo, Http::STATUS_CREATED, ['ETag' => '"' . $photo['version'] . '"']);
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

	/**
	 * Refresh capture dates and coordinates of a trip's photos from Files
	 *
	 * Re-reads EXIF capture dates and GPS coordinates from each photo's file without changing
	 * stops, notes, cover photo or hidden state. At most 15 requests per minute and user (more gives 429).
	 *
	 * @param string $id Trip id
	 * @return DataResponse<Http::STATUS_OK, TripbookTripPhotoRefresh, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Counts of updated, unchanged and missing photos, and the refreshed trip
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 15, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/trips/{id}/photos/refresh')]
	public function refreshPhotos(string $id): DataResponse {
		$userId = $this->currentUser->id();
		try {
			$result = $this->importer->refresh($userId, $id);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
		$details = $this->details->of($userId, $id);
		return $details === null
			? RestEntities::notFound()
			: new DataResponse([...$result, 'trip' => $details]);
	}

	/**
	 * Create a stop of a trip by hand
	 *
	 * Adds a stop without photos to the trip; when `placeId` is given, links it as confirmed and
	 * marks the place visited in the same transaction.
	 *
	 * @param string $id Trip id
	 * @param ?string $name Optional stop name (1-255 characters)
	 * @param ?string $placeId Optional live place of the user
	 * @param ?string $date Optional calendar date YYYY-MM-DD
	 * @param ?string $note Optional Markdown note
	 * @param ?float $latitude Optional latitude for a stop placed without a place
	 * @param ?float $longitude Optional longitude for a stop placed without a place
	 * @param ?int $position Optional manual order within the day (0 or greater)
	 * @return DataResponse<Http::STATUS_CREATED, TripbookCreatedStop, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 201: Created; the stop and (when `placeId` was given) the place
	 * 400: Invalid fields
	 * 404: Unknown, deleted or other user's trip or place
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/trips/{id}/stops')]
	public function createStop(
		string $id,
		?string $name = null,
		?string $placeId = null,
		?string $date = null,
		?string $note = null,
		?float $latitude = null,
		?float $longitude = null,
		?int $position = null,
	): DataResponse {
		try {
			$created = $this->stopVisits->create($this->currentUser->id(), $id, $name, $placeId, $date, $note, $latitude, $longitude, $position);
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
		/** @var TripbookSyncStop $stop Serializer rows have the documented shape */
		$stop = Serializer::toArray($created['stop']);
		/** @var ?TripbookSyncPlace $place Serializer rows have the documented shape */
		$place = $created['place'] === null ? null : Serializer::toArray($created['place']);
		return new DataResponse(['stop' => $stop, 'place' => $place], Http::STATUS_CREATED);
	}

	/**
	 * Group the photos of a trip into stops
	 *
	 * Photos that belong to no stop are put into stops by when and where they were taken; the
	 * stops that exist stay as they are. Imports do this already: this is for photos that were
	 * left without a stop.
	 *
	 * @param string $id Trip id
	 * @return DataResponse<Http::STATUS_OK, TripbookTripDetails, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: The trip after grouping
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/trips/{id}/stops/group')]
	public function groupStops(string $id): DataResponse {
		$userId = $this->currentUser->id();
		try {
			$this->tripStops->group($userId, $id);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
		$details = $this->details->of($userId, $id);
		return $details === null ? RestEntities::notFound() : new DataResponse($details);
	}

	/**
	 * Name some stops of a trip
	 *
	 * Gives the next unnamed stops of the trip, a few per call, the name of what is where their
	 * photos were taken (a sight, or the village, town or city), in the language of the user.
	 * The server does this in the background too; calling it shows the names sooner. At most
	 * 30 requests per minute and user.
	 *
	 * @param string $id Trip id
	 * @param ?string $after `next` of the call before this one; leave out to start
	 * @return DataResponse<Http::STATUS_OK, TripbookStopNaming, array{}>|DataResponse<Http::STATUS_NOT_FOUND|Http::STATUS_BAD_GATEWAY, TripbookError, array{}>
	 *
	 * 200: The stops that got a name; `next` is null when no stop is left to look at
	 * 404: Unknown, deleted or other user's trip
	 * 502: The geocoding service did not answer
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/trips/{id}/stops/name')]
	public function nameStops(string $id, ?string $after = null): DataResponse {
		$userId = $this->currentUser->id();
		$trip = $this->trips->findOwned($userId, $id);
		if ($trip === null || $trip->deleted) {
			return RestEntities::notFound();
		}
		try {
			$run = $this->stopNames->nameNext($userId, $id, $after, self::STOPS_NAMED_PER_CALL, $this->l10nFactory->findLanguage());
		} catch (UpstreamFailed) {
			return RestEntities::error(Http::STATUS_BAD_GATEWAY, ['geocoding' => 'the geocoding service is not available']);
		}
		/** @var list<TripbookSyncStop> $stops Serializer rows have the documented shape */
		$stops = array_map(Serializer::toArray(...), $run->named);
		return new DataResponse(['stops' => $stops, 'next' => $run->next]);
	}

	/**
	 * Get the route of a trip
	 *
	 * The way from stop to stop, in the order they were visited: on foot for nearby stops up
	 * to 2 km apart (`kind: "foot"`), by road where a road joins further ones (`kind: "road"`),
	 * and a straight leg (`kind: "straight"`) where none does, where the next stop is more than
	 * 500 km away, or while the routing service does not answer.
	 * Coordinates are longitude and latitude, as in GeoJSON. At most 60 requests per minute and user (more gives 429).
	 *
	 * @param string $id Trip id
	 * @param ?string $day Optional YYYY-MM-DD date (or `undated`) to limit the route to that day's stops
	 * @return DataResponse<Http::STATUS_OK, TripbookTripRoute, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: The route and its length in metres; no segments with fewer than two located stops
	 * 400: Invalid `day` parameter
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/trips/{id}/route')]
	public function route(string $id, ?string $day = null): DataResponse {
		if ($day !== null && $day !== StopPositions::UNDATED && preg_match('/^\d{4}-\d{2}-\d{2}\z/', $day) !== 1) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, ['day' => 'must be YYYY-MM-DD or undated']);
		}
		$userId = $this->currentUser->id();
		$trip = $this->trips->findOwned($userId, $id);
		if ($trip === null || $trip->deleted) {
			return RestEntities::notFound();
		}
		$photos = $this->tripPhotoRepository->findLiveByTrip($userId, $id);
		$stops = $this->stops->findLiveByTrip($userId, $id);
		$places = $stops === [] ? [] : $this->places->findAllLive($userId);
		return new DataResponse($this->tripRoute->between($userId, $id, StopPositions::of($photos, $day, $stops, $places), $day));
	}

	/**
	 * Export a trip as GPX 1.1
	 *
	 * Downloads a GPX 1.1 XML file containing the located stops of the trip as waypoints and its
	 * road route as track segments. At most 30 requests per minute and user (more gives 429).
	 *
	 * @param string $id Trip id
	 * @return DataDownloadResponse<Http::STATUS_OK, 'application/gpx+xml', array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: GPX 1.1 XML file
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/trips/{id}/gpx')]
	public function gpx(string $id): DataDownloadResponse|DataResponse {
		$userId = $this->currentUser->id();
		$trip = $this->trips->findOwned($userId, $id);
		if ($trip === null || $trip->deleted) {
			return RestEntities::notFound();
		}
		$photos = $this->tripPhotoRepository->findLiveByTrip($userId, $id);
		$stops = $this->stops->findLiveByTrip($userId, $id);
		$places = $stops === [] ? [] : $this->places->findAllLive($userId);
		$positions = StopPositions::of($photos, null, $stops, $places);
		$route = $this->tripRoute->between($userId, $id, $positions);
		$waypoints = GpxExporter::waypoints($positions, $stops, $places);
		return new DataDownloadResponse(
			GpxExporter::build($trip->name, $trip->notes, $waypoints, $route),
			GpxExporter::filename($trip->name),
			GpxExporter::CONTENT_TYPE,
		);
	}

	/**
	 * Export a trip as iCalendar (.ics)
	 *
	 * Downloads an RFC 5545 `.ics` calendar file containing the trip date span, private bookings
	 * (lodging, flights, trains, car rentals, activities with confirmation codes and notes) and
	 * dated stops, ready to import into Nextcloud Calendar, Apple Calendar or Google Calendar.
	 * At most 30 requests per minute and user (more gives 429).
	 *
	 * @param string $id Trip id
	 * @return DataDownloadResponse<Http::STATUS_OK, 'text/calendar', array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: iCalendar (.ics) file
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/trips/{id}/ics')]
	public function ics(string $id): DataDownloadResponse|DataResponse {
		$userId = $this->currentUser->id();
		$trip = $this->trips->findOwned($userId, $id);
		if ($trip === null || $trip->deleted) {
			return RestEntities::notFound();
		}
		$bookings = $this->bookings->findLiveByTrip($userId, $id);
		$stops = $this->stops->findLiveByTrip($userId, $id);
		$photos = $this->tripPhotoRepository->findLiveByTrip($userId, $id);
		/** @var array<string, true> $placeIds */
		$placeIds = [];
		foreach ($stops as $stop) {
			if ($stop->placeId !== null) {
				$placeIds[$stop->placeId] = true;
			}
		}
		$places = $placeIds === []
			? []
			: array_values(array_filter(
				$this->places->findOwnedByIds($userId, array_keys($placeIds)),
				static fn (Place $place): bool => !$place->deleted,
			));
		return new DataDownloadResponse(
			IcsExporter::build($trip, $bookings, $stops, $photos, $places),
			IcsExporter::filename($trip->name),
			IcsExporter::CONTENT_TYPE,
		);
	}

	/**
	 * Preview waypoints from a GPX 1.0/1.1 file against stops already in a trip
	 *
	 * Parses `<wpt>` waypoints (or `<rtept>` route points when no waypoints are present) and
	 * reports how many already match a stop of the trip (same day, same name, within 25 m)
	 * without saving anything. At most 30 requests per minute and user (more gives 429).
	 *
	 * @param string $id Trip id
	 * @param string $xml GPX XML content (at most 2 MB and 200 waypoints)
	 * @return DataResponse<Http::STATUS_OK, TripbookTripGpxPreview, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Total waypoints and how many match existing stops of the trip
	 * 400: Invalid or empty GPX XML
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/trips/{id}/gpx/preview')]
	public function previewGpx(string $id, string $xml): DataResponse {
		try {
			$waypoints = GpxImporter::parse($xml);
			return new DataResponse($this->stopVisits->previewWaypoints($this->currentUser->id(), $id, $waypoints));
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
	}

	/**
	 * Import waypoints from a GPX 1.0/1.1 file as ordered stops of a trip
	 *
	 * Reads `<wpt>` waypoints (or `<rtept>` route points when no waypoints are present) and
	 * appends them as stops of the trip in one transaction. At most 30 requests per minute and
	 * user (more gives 429).
	 *
	 * @param string $id Trip id
	 * @param string $xml GPX XML content (at most 2 MB and 200 waypoints)
	 * @param bool $skipDuplicates When true, skips waypoints that match an existing stop (same day, same name, within 25 m)
	 * @return DataResponse<Http::STATUS_OK, TripbookTripGpxImport, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Number of stops imported and the updated trip
	 * 400: Invalid or empty GPX XML
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/trips/{id}/gpx')]
	public function importGpx(string $id, string $xml, bool $skipDuplicates = false): DataResponse {
		$userId = $this->currentUser->id();
		try {
			$waypoints = GpxImporter::parse($xml);
			$added = $this->stopVisits->importWaypoints($userId, $id, $waypoints, $skipDuplicates);
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
		$details = $this->details->of($userId, $id);
		return $details === null
			? RestEntities::notFound()
			: new DataResponse(['added' => $added, 'trip' => $details]);
	}

	/**
	 * Get the places of a trip
	 *
	 * The places of the user that the stops of the trip were at, and a suggestion for each stop
	 * that the user decided nothing about: the nearest place with coordinates within the
	 * `matchRadiusM` of the settings. A suggestion is never stored: accept it with
	 * `POST /stops/{id}/place`, or reject it by updating the stop.
	 *
	 * @param string $id Trip id
	 * @return DataResponse<Http::STATUS_OK, TripbookTripPlaces, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: `places`: the confirmed and the suggested places, each once; `suggestions`: the suggested place of each stop that has one
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/trips/{id}/places')]
	public function places(string $id): DataResponse {
		$places = $this->tripPlaces->of($this->currentUser->id(), $id);
		return $places === null ? RestEntities::notFound() : new DataResponse($places);
	}

	/**
	 * List relative Nextcloud Files paths of visible local photos in a trip
	 *
	 * Used by WebDAV clients to add a trip's local photos to a Nextcloud Photos album without copying files.
	 *
	 * @param string $id Trip id
	 * @return DataResponse<Http::STATUS_OK, list<TripbookTripPhotoFile>, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Visible local trip photos with their file id and relative path
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/trips/{id}/photos/files')]
	public function listPhotoFiles(string $id): DataResponse {
		try {
			return new DataResponse($this->importer->listPhotoFiles($this->currentUser->id(), $id));
		} catch (NotFound) {
			return RestEntities::notFound();
		}
	}

	/**
	 * Record local trip photos as confirmed in the linked Nextcloud Photos album
	 *
	 * Called after a WebDAV client confirms files exist in or were added to the linked Nextcloud
	 * Photos album, so photos later removed from that album stay in the trip without being re-added.
	 *
	 * @param string $id Trip id
	 * @param string $album Linked Nextcloud Photos album name
	 * @param list<int> $fileIds Nextcloud file ids confirmed present in the album
	 * @return DataResponse<Http::STATUS_OK, TripbookTripPhotosMarkedSynced, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Number of trip photos marked as confirmed in the album
	 * 400: Invalid album name or file id list
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/trips/{id}/photos/mark-synced')]
	public function markPhotosSynced(string $id, string $album, array $fileIds = []): DataResponse {
		$cleanIds = [];
		/** @var mixed $rawId */
		foreach ($fileIds as $rawId) {
			if (!is_int($rawId) || $rawId <= 0) {
				return RestEntities::error(Http::STATUS_BAD_REQUEST, ['fileIds' => 'must be a list of positive file ids']);
			}
			$cleanIds[] = $rawId;
		}
		try {
			$marked = $this->importer->markPhotosSyncedToAlbum($this->currentUser->id(), $id, $album, $cleanIds);
			return new DataResponse(['marked' => $marked]);
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
	}

	/**
	 * Link or change the photo album / folder source of a trip
	 *
	 * @param string $id Trip id
	 * @param 'album'|'folder'|'immich' $kind Source kind
	 * @param string $ref Album name (Photos), folder file id (Files), or Immich album UUID
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncTrip, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Updated trip with its linked source and `ETag`
	 * 400: Invalid kind or ref
	 * 404: Unknown, deleted or other user's trip or folder
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/trips/{id}/source')]
	public function setSource(string $id, string $kind, string $ref): DataResponse {
		try {
			/** @var TripbookSyncTrip $trip */
			$trip = $this->importer->setSource($this->currentUser->id(), $id, ['kind' => $kind, 'ref' => $ref]);
			return new DataResponse($trip, Http::STATUS_OK, ['ETag' => '"' . $trip['version'] . '"']);
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
	}

	/**
	 * Unlink the photo album / folder source from a trip
	 *
	 * Does not remove any photos from the trip or from external albums/folders.
	 *
	 * @param string $id Trip id
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncTrip, array{ETag: string}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Updated trip with `source: null` and `ETag`
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/trips/{id}/source')]
	public function clearSource(string $id): DataResponse {
		try {
			/** @var TripbookSyncTrip $trip */
			$trip = $this->importer->setSource($this->currentUser->id(), $id, null);
			return new DataResponse($trip, Http::STATUS_OK, ['ETag' => '"' . $trip['version'] . '"']);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
	}

	/**
	 * Synchronize a trip bidirectionally with a Nextcloud Files folder
	 *
	 * Links (or creates) the folder, moves any photos uploaded directly to `<photo_folder>/trips/<id>/`
	 * into it (preserving their fileIds), and imports any new images from the folder.
	 *
	 * @param string $id Trip id
	 * @param ?int $folderId Existing folder file id to link and sync (omit to sync current linked folder)
	 * @param ?string $createFolderPath Optional relative folder path to create/reuse under Files
	 * @return DataResponse<Http::STATUS_OK, TripbookTripFolderSync, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_LOCKED|Http::STATUS_INSUFFICIENT_STORAGE, TripbookError, array{}>
	 *
	 * 200: Sync summary (`folderId`, `folderPath`, `pulled`, `moved`, `trip`)
	 * 400: Invalid path or no folder linked
	 * 404: Unknown trip or folder
	 * 423: Target folder/file is locked
	 * 507: Storage full
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/trips/{id}/sync-folder')]
	public function syncFolder(string $id, ?int $folderId = null, ?string $createFolderPath = null): DataResponse {
		try {
			/** @var TripbookTripFolderSync $result */
			$result = $this->importer->syncFolder($this->currentUser->id(), $id, $folderId, $createFolderPath);
			return new DataResponse($result);
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		} catch (NotFound) {
			return RestEntities::notFound();
		} catch (QuotaExceeded $e) {
			return RestEntities::fileNotWritable($e);
		}
	}

	/**
	 * Synchronize a trip bidirectionally with an Immich album
	 *
	 * Links or creates an Immich album, pulls new album images into the trip, and pushes visible
	 * trip photos missing from the album (uploading local Files photos with SHA-1 deduplication).
	 * If the user's Immich API key is read-only, pulls still succeed and `readOnly: true` is returned
	 * (or `403` when creating a brand-new album).
	 *
	 * @param string $id Trip id
	 * @param ?string $albumId Existing Immich album UUID to link and sync (omit to sync current linked album)
	 * @param ?string $createAlbumName Optional name of a new Immich album to create, link and populate
	 * @return DataResponse<Http::STATUS_OK, TripbookTripImmichSync, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_FORBIDDEN|Http::STATUS_NOT_FOUND|Http::STATUS_BAD_GATEWAY, TripbookError, array{}>
	 *
	 * 200: Sync summary (`albumId`, `albumName`, `pulled`, `pushed`, `skipped`, `readOnly`, `hasMore`, `trip`)
	 * 400: Immich not configured/connected, invalid album name, or no album linked
	 * 403: Immich API key lacks write permissions to create an album
	 * 404: Unknown trip or Immich album
	 * 502: Immich did not answer
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/trips/{id}/sync-immich')]
	public function syncImmich(string $id, ?string $albumId = null, ?string $createAlbumName = null): DataResponse {
		try {
			/** @var TripbookTripImmichSync $result */
			$result = $this->immichSync->sync($this->currentUser->id(), $id, $albumId, $createAlbumName);
			return new DataResponse($result);
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		} catch (ImmichForbidden) {
			return RestEntities::error(Http::STATUS_FORBIDDEN, ['immich' => 'read_only']);
		} catch (NotFound) {
			return RestEntities::notFound();
		} catch (UpstreamFailed) {
			return RestEntities::error(Http::STATUS_BAD_GATEWAY, ['immich' => 'Could not reach Immich']);
		}
	}
}
