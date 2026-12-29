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
use OCA\Tripbook\Service\TripExpenses;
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
 * REST API for per-trip expenses with optional booking links and zero-copy Nextcloud Files
 * receipt attachments.
 *
 * All writes go through EntityWriter so changes are versioned and visible in `/sync/pull`.
 * Limits: `title` 1..200 chars, `amount` > 0 up to 999,999,999.99 (rounded to 2 decimals),
 * `currency` 3-letter uppercase ISO 4217 code, `notes` max 2000 chars, up to 10 attachments
 * per expense, 1000 live expenses per trip, and 25 MB per uploaded attachment.
 *
 * @psalm-import-type TripbookExpense from ResponseDefinitions
 * @psalm-import-type TripbookDeleted from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class TripExpenseController extends OCSController {
	private const array ALLOWED_FIELDS = [
		'category',
		'title',
		'amount',
		'currency',
		'date',
		'notes',
		'bookingId',
		'fileIds',
		'position',
	];

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly CurrentUser $currentUser,
		private readonly TripExpenses $expenses,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List expenses of a trip
	 *
	 * @param string $id Trip id
	 * @return DataResponse<Http::STATUS_OK, list<TripbookExpense>, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Expenses ordered by date, then position
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/trips/{id}/expenses')]
	public function index(string $id): DataResponse {
		try {
			return new DataResponse($this->expenses->listExpenses($this->currentUser->id(), $id));
		} catch (NotFound) {
			return RestEntities::notFound();
		}
	}

	/**
	 * Record an expense on a trip
	 *
	 * @param string $id Trip id
	 * @param string $category Expense category (lodging, transport, food, activity, shopping, other)
	 * @param string $title Short description of the expense (1..200 characters)
	 * @param float $amount Positive amount (rounded to 2 decimal places)
	 * @param string $currency 3-letter ISO 4217 currency code (e.g. EUR, USD)
	 * @param ?string $date Expense date (YYYY-MM-DD)
	 * @param ?string $notes Optional notes (max 2000 characters)
	 * @param ?string $bookingId Optional UUID v7 of a booking in the same trip
	 * @param list<int> $fileIds Nextcloud Files IDs to attach as receipts (zero-copy, max 10)
	 * @param ?int $position Optional manual position (>= 0)
	 * @return DataResponse<Http::STATUS_CREATED, TripbookExpense, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 201: Created expense; `ETag` is its sync version
	 * 400: Invalid fields, unknown Nextcloud file id or 1000-expense per-trip limit exceeded
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/trips/{id}/expenses')]
	public function create(
		string $id,
		string $category = 'other',
		string $title = '',
		float $amount = 0.0,
		string $currency = '',
		?string $date = null,
		?string $notes = null,
		?string $bookingId = null,
		array $fileIds = [],
		?int $position = null,
	): DataResponse {
		try {
			$expense = $this->expenses->create($this->currentUser->id(), $id, [
				'category' => $category,
				'title' => $title,
				'amount' => $amount,
				'currency' => $currency,
				'date' => $date,
				'notes' => $notes,
				'bookingId' => $bookingId,
				'fileIds' => $fileIds,
				'position' => $position,
			]);
			return new DataResponse($expense, Http::STATUS_CREATED, ['ETag' => '"' . $expense['version'] . '"']);
		} catch (NotFound) {
			return RestEntities::notFound();
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		}
	}

	/**
	 * Update an expense of a trip
	 *
	 * Writable fields: `category`, `title`, `amount`, `currency`, `date`, `notes`, `bookingId`,
	 * `fileIds`, `position`.
	 *
	 * @param string $id Trip id
	 * @param string $expenseId Expense id
	 * @return DataResponse<Http::STATUS_OK, TripbookExpense, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Updated expense; `ETag` is its sync version
	 * 400: Invalid fields or unknown newly added Nextcloud file id
	 * 404: Unknown, deleted or other user's trip or expense
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/trips/{id}/expenses/{expenseId}')]
	public function update(string $id, string $expenseId): DataResponse {
		$params = $this->request->getParams();
		$fields = [];
		foreach (self::ALLOWED_FIELDS as $field) {
			if (array_key_exists($field, $params)) {
				/** @psalm-suppress MixedAssignment validated by ExpenseValidator */
				$fields[$field] = $params[$field];
			}
		}

		try {
			$expense = $this->expenses->update($this->currentUser->id(), $id, $expenseId, $fields);
			return new DataResponse($expense, Http::STATUS_OK, ['ETag' => '"' . $expense['version'] . '"']);
		} catch (NotFound) {
			return RestEntities::notFound();
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		}
	}

	/**
	 * Delete an expense from a trip (soft-deleted tombstone; attached Nextcloud Files stay untouched)
	 *
	 * @param string $id Trip id
	 * @param string $expenseId Expense id
	 * @return DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Expense deleted; `version` is the deletion version
	 * 404: Unknown, deleted or other user's trip or expense
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/trips/{id}/expenses/{expenseId}')]
	public function destroy(string $id, string $expenseId): DataResponse {
		try {
			$version = $this->expenses->delete($this->currentUser->id(), $id, $expenseId);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
		return new DataResponse(['id' => $expenseId, 'version' => $version]);
	}

	/**
	 * Download a receipt file attached to an expense
	 *
	 * @param string $id Trip id
	 * @param string $expenseId Expense id
	 * @param int $fileId Nextcloud file id attached to the expense
	 * @return FileDisplayResponse<Http::STATUS_OK, array{Content-Type: string, X-Content-Type-Options: string}>|Response<Http::STATUS_NOT_MODIFIED, array{ETag: string}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Attachment bytes
	 * 304: Not modified (ETag matches If-None-Match)
	 * 404: Unknown trip, expense, unlinked fileId or file missing in Files (OCS JSON)
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[RequestHeader(name: 'if-none-match', description: 'Cached attachment ETag for conditional GET')]
	#[ApiRoute(verb: 'GET', url: '/api/v1/trips/{id}/expenses/{expenseId}/attachments/{fileId}')]
	public function downloadAttachment(string $id, string $expenseId, int $fileId): FileDisplayResponse|Response|DataResponse {
		try {
			$file = $this->expenses->findAttachmentFile($this->currentUser->id(), $id, $expenseId, $fileId);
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
	 * Upload raw receipt bytes, store them in Nextcloud Files and link them to the expense
	 *
	 * Stored under `<photo_folder>/expenses/<expenseId>/<name>`. Repeating the same upload (same
	 * name and SHA-256) is idempotent and does not duplicate the file.
	 *
	 * @param string $id Trip id
	 * @param string $expenseId Expense id
	 * @param string $name File name (1..200 characters, e.g. receipt.pdf)
	 * @return DataResponse<Http::STATUS_OK, TripbookExpense, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND|Http::STATUS_REQUEST_ENTITY_TOO_LARGE|Http::STATUS_LOCKED|Http::STATUS_INSUFFICIENT_STORAGE, TripbookError, array{}>
	 *
	 * 200: Stored and linked; returns the updated expense and `ETag`
	 * 400: Missing/invalid name, empty/unreadable body, or 10-attachment limit reached
	 * 404: Unknown, deleted or other user's trip or expense
	 * 413: Body larger than 25 MB
	 * 423: Target file is locked; try again later
	 * 507: The user's storage is full
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 200, period: 600)]
	#[RequestHeader(name: 'content-length', description: 'Size of the body in bytes, at most 26214400')]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/trips/{id}/expenses/{expenseId}/attachments')]
	public function uploadAttachment(string $id, string $expenseId, string $name = ''): DataResponse {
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

			$expense = $this->expenses->uploadAttachment(
				$this->currentUser->id(),
				$id,
				$expenseId,
				$trimmedName,
				$content,
				$sha256,
			);
			return new DataResponse($expense, Http::STATUS_OK, ['ETag' => '"' . $expense['version'] . '"']);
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
