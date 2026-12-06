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
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\BoundedStream;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\PhotoFiles;
use OCA\Tripbook\Service\PhotoService;
use OCA\Tripbook\Service\RestEntities;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\FileDisplayResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * Photo content. Photo rows themselves are created, edited and deleted through sync push
 * (type "photo") or PhotoCrudController (which also imports from Commons); see
 * docs/sync-protocol.md.
 *
 * An OCSController works for the raw-body upload: for a PUT whose Content-Type is neither
 * JSON nor form data, IRequest::$put is a stream of the body, and the OCS-APIRequest header
 * satisfies CSRF as for the other endpoints.
 *
 * @psalm-import-type TripbookSyncPhoto from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class PhotoController extends OCSController {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly CurrentUser $currentUser,
		private readonly PhotoService $photoService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Upload the content of a photo
	 *
	 * The raw request body is the image (at most 25 MB) and Content-Type its type, which the
	 * server checks against the bytes: what the image is, is what gets stored (the body is
	 * not described in this spec: the extractor has no raw-body request type). Uploading
	 * again replaces the content. The photo and its place get a new version. At most 600
	 * uploads per 10 minutes and user (more gives 429).
	 *
	 * @param string $id Photo id
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncPhoto, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_REQUEST_ENTITY_TOO_LARGE|Http::STATUS_UNSUPPORTED_MEDIA_TYPE|Http::STATUS_LOCKED|Http::STATUS_INSUFFICIENT_STORAGE, TripbookError, array{}>
	 *
	 * 200: Content stored; the photo row
	 * 400: Empty or unreadable body, or no Content-Length (chunked uploads are not supported)
	 * 404: Unknown, deleted or other user's photo
	 * 413: Body larger than 25 MB
	 * 415: Content-Type, or the body itself, is not image/jpeg, image/png, image/webp or image/heic
	 * 423: The photo's file is locked; try again later
	 * 507: The user's storage is full
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 600, period: 600)]
	#[RequestHeader(name: 'content-type', description: 'Type of the image: image/jpeg, image/png, image/webp or image/heic')]
	#[RequestHeader(name: 'content-length', description: 'Size of the body in bytes, at most 26214400')]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/photos/{id}/content')]
	public function uploadContent(string $id): DataResponse {
		$declared = strtolower(trim(explode(';', $this->request->getHeader('content-type'))[0]));
		if (!isset(PhotoFiles::EXTENSIONS[$declared])) {
			return self::unsupportedType();
		}
		$length = $this->request->getHeader('content-length');
		if ($length !== '' && (int)$length > PhotoService::MAX_BYTES) {
			return self::tooLarge();
		}
		$userId = $this->currentUser->id();
		try {
			$this->photoService->find($userId, $id);
		} catch (NotFound) {
			return self::notFound();
		}

		/** @psalm-suppress NoInterfaceProperties IRequest documents it: @property-read array|resource $put */
		$body = $this->request->put;
		if (!is_resource($body)) {
			return self::emptyBody();
		}
		try {
			$content = BoundedStream::copy($body, PhotoService::MAX_BYTES);
		} catch (TooLarge) {
			return self::tooLarge();
		} catch (UnreadableStream) {
			return self::emptyBody();
		}
		try {
			if (BoundedStream::size($content) === 0) {
				return self::emptyBody();
			}
			// The bytes say what the image is; the header only what the client believes.
			$mime = PhotoFiles::typeOf($content);
			if ($mime === null) {
				return self::unsupportedType();
			}
			$photo = $this->photoService->storeContent($userId, $id, $mime, $content);
		} catch (NotFound) {
			return self::notFound();
		} catch (QuotaExceeded|FileLocked $e) {
			return RestEntities::fileNotWritable($e);
		} finally {
			// Files closes the stream it writes from; close it here on the other paths.
			/** @psalm-suppress RedundantCondition psalm cannot know that storeContent() closed it */
			if (is_resource($content)) {
				fclose($content);
			}
		}

		/** @var TripbookSyncPhoto $data Serializer rows have the documented shape */
		$data = $this->photoService->toArray($photo);
		return new DataResponse($data);
	}

	/**
	 * Get a preview of a photo
	 *
	 * The image is scaled to fit in x by y pixels, keeping its aspect ratio. Nextcloud rounds
	 * the requested size up to a power of four (at least 64), so the image can be larger.
	 *
	 * @param string $id Photo id
	 * @param int<1, 2048> $x Maximum width
	 * @param int<1, 2048> $y Maximum height
	 * @return FileDisplayResponse<Http::STATUS_OK, array{Content-Type: string}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: The preview image
	 * 404: Unknown, deleted or other user's photo, no content uploaded, file deleted in Files, or no preview available
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/photos/{id}/preview')]
	public function preview(string $id, int $x = 512, int $y = 512): FileDisplayResponse|DataResponse {
		// NoCSRFRequired: the web UI shows the preview in an <img>, which cannot send the
		// OCS-APIRequest header; this is a read-only GET of the user's own photo.
		// Defaults are literals (= PhotoService::DEFAULT_PREVIEW_SIZE): the OpenAPI extractor does
		// not resolve class constants. The framework enforces the documented ranges (400).
		try {
			$preview = $this->photoService->preview($this->currentUser->id(), $id, $x, $y);
		} catch (NotFound) {
			return self::notFound();
		}
		return new FileDisplayResponse($preview, Http::STATUS_OK, ['Content-Type' => $preview->getMimeType()]);
	}

	/** @return DataResponse<Http::STATUS_BAD_REQUEST, TripbookError, array{}> */
	private static function emptyBody(): DataResponse {
		return RestEntities::error(Http::STATUS_BAD_REQUEST, ['body' => 'must be the image content']);
	}

	/** @return DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}> */
	private static function notFound(): DataResponse {
		return RestEntities::error(Http::STATUS_NOT_FOUND, ['id' => 'photo not found']);
	}

	/** @return DataResponse<Http::STATUS_UNSUPPORTED_MEDIA_TYPE, TripbookError, array{}> */
	private static function unsupportedType(): DataResponse {
		return RestEntities::error(Http::STATUS_UNSUPPORTED_MEDIA_TYPE, ['Content-Type' => 'must be one of ' . implode(', ', array_keys(PhotoFiles::EXTENSIONS))]);
	}

	/** @return DataResponse<Http::STATUS_REQUEST_ENTITY_TOO_LARGE, TripbookError, array{}> */
	private static function tooLarge(): DataResponse {
		return RestEntities::error(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, ['body' => 'must be at most ' . PhotoService::MAX_BYTES . ' bytes']);
	}

}
