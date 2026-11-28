<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\SyncRepository;
use OCA\Tripbook\Exception\FileLocked;
use OCA\Tripbook\Exception\QuotaExceeded;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Serializer;
use OCA\Tripbook\Sync\Uuid;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

/**
 * Shared REST behaviour of the entity controllers (a service, not a base class: the OpenAPI
 * extractor wants controllers to extend OCSController directly).
 *
 * Every write goes through EntityWriter, so REST and sync validate and version identically; REST differs only in that a conflict
 * applies nothing (`abortOnConflict`) and in how outcomes map to HTTP:
 *
 * - tombstones are "gone": 404 for GET, PUT and DELETE (and absent from lists);
 * - `ETag: "<version>"` on every entity response; PUT requires `If-Match` (428), a stale one
 *   that conflicts gives 412 with the current entity;
 * - validation and invalid ids give 400, unknown or foreign ids 404, an existing id or an
 *   existing live membership pair 409.
 *
 * Request bodies are read with getParams() because the fields are the entity's (validated
 * by its validator), not fixed method parameters.
 *
 * @psalm-import-type TripbookError from ResponseDefinitions
 */
final class RestEntities {
	/** Keys of getParams() that are never entity fields: framework, route and read-only columns. */
	private const array NOT_FIELDS = ['_route', 'format', 'place', 'id', 'version', 'deleted', 'createdAt', 'updatedAt'];
	/** If-Match: a quoted or bare version number. */
	private const string IF_MATCH = '/^(?:"(\d{1,18})"|(\d{1,18}))\z/';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly CurrentUser $currentUser,
		private readonly EntityWriter $writer,
	) {
	}

	/**
	 * @template T of object
	 * @param SyncRepository<T> $repository
	 * @return DataResponse<Http::STATUS_*, array<string, mixed>, array<string, string>>
	 */
	public function show(SyncRepository $repository, string $id): DataResponse {
		$row = $repository->findOwned($this->currentUser->id(), $id);
		return $row === null || self::isDeleted($row)
			? self::notFound()
			: self::entity(Http::STATUS_OK, Serializer::toArray($row));
	}

	/**
	 * @template T of object
	 * @param SyncRepository<T> $repository
	 * @param array<string, mixed> $fixedFields fields the route decides (e.g. the parent), applied over the body's
	 * @return DataResponse<Http::STATUS_*, array<string, mixed>, array<string, string>>
	 */
	public function create(string $type, SyncRepository $repository, IRequest $request, array $fixedFields = []): DataResponse {
		$userId = $this->currentUser->id();
		$fields = [...$this->fields($request), ...$fixedFields];
		/** @var mixed $given */
		$given = $request->getParams()['id'] ?? null;
		if ($given !== null && !is_string($given)) {
			return self::error(Http::STATUS_BAD_REQUEST, ['id' => 'must be a lowercase UUID v7']);
		}
		$id = $given ?? Uuid::v7();

		// POST creates: it must not turn into an update of an existing row (writers of one
		// user are serialized, but this check is outside their transaction; a lost race only
		// makes this POST an update of a row the same user just created).
		$existing = Uuid::isV7($id) ? $repository->findOwned($userId, $id) : null;
		if ($existing !== null) {
			// A tombstone is gone in REST: the id is not reusable and is not revealed as a conflict.
			return self::isDeleted($existing) ? self::notFound() : self::entity(Http::STATUS_CONFLICT, Serializer::toArray($existing));
		}
		return $this->respond($this->writer->apply($userId, new Mutation($type, $id, Mutation::UPSERT, null, $fields), true), Http::STATUS_CREATED);
	}

	/**
	 * @template T of object
	 * @param SyncRepository<T> $repository
	 * @param string $ifMatch raw If-Match header, empty when absent
	 * @return DataResponse<Http::STATUS_*, array<string, mixed>, array<string, string>>
	 */
	public function update(string $type, SyncRepository $repository, IRequest $request, string $ifMatch, string $id): DataResponse {
		$userId = $this->currentUser->id();
		$current = $repository->findOwned($userId, $id);
		if ($current === null || self::isDeleted($current)) {
			return self::notFound();
		}

		$header = $ifMatch;
		if ($header === '') {
			return self::error(Http::STATUS_PRECONDITION_REQUIRED, ['If-Match' => 'required: the version the client last read, e.g. "3"']);
		}
		if (preg_match(self::IF_MATCH, trim($header), $match) !== 1) {
			return self::error(Http::STATUS_BAD_REQUEST, ['If-Match' => 'must be a version number, quoted or bare']);
		}
		$baseVersion = (int)($match[1] !== '' ? $match[1] : $match[2]);

		return $this->respond($this->writer->apply($userId, new Mutation($type, $id, Mutation::UPSERT, $baseVersion, $this->fields($request)), true), Http::STATUS_OK);
	}

	/**
	 * @template T of object
	 * @param SyncRepository<T> $repository
	 * @return DataResponse<Http::STATUS_*, array<string, mixed>, array<string, string>>
	 */
	public function delete(string $type, SyncRepository $repository, string $id): DataResponse {
		$userId = $this->currentUser->id();
		$current = $repository->findOwned($userId, $id);
		if ($current === null || self::isDeleted($current)) {
			return self::notFound();
		}
		$result = $this->writer->apply($userId, new Mutation($type, $id, Mutation::DELETE, null, []));
		if ($result->status !== ApplyResult::APPLIED || $result->version === null) {
			return $this->respond($result, Http::STATUS_OK);
		}
		return new DataResponse(['id' => $id, 'version' => $result->version]);
	}

	/**
	 * The request body as entity fields.
	 *
	 * @return array<string, mixed>
	 */
	private function fields(IRequest $request): array {
		$fields = [];
		/** @var mixed $value */
		foreach ($request->getParams() as $name => $value) {
			if (!in_array($name, self::NOT_FIELDS, true)) {
				/** @psalm-suppress MixedAssignment */
				$fields[(string)$name] = $value;
			}
		}
		return $fields;
	}

	/**
	 * @param Http::STATUS_* $successStatus
	 * @return DataResponse<Http::STATUS_*, array<string, mixed>, array<string, string>>
	 */
	private function respond(ApplyResult $result, int $successStatus): DataResponse {
		$server = $result->server ?? [];
		return match ($result->status) {
			ApplyResult::APPLIED => self::entity($successStatus, $server),
			ApplyResult::CONFLICT => self::entity(Http::STATUS_PRECONDITION_FAILED, $server),
			default => match ($result->reason) {
				ApplyResult::REASON_DUPLICATE => self::entity(Http::STATUS_CONFLICT, $server),
				ApplyResult::REASON_VALIDATION => self::error(Http::STATUS_BAD_REQUEST, self::errorsOf($server)),
				ApplyResult::REASON_INVALID_ID => self::error(Http::STATUS_BAD_REQUEST, ['id' => 'must be a lowercase UUID v7']),
				// not_found, deleted: tombstones are gone in REST.
				default => self::notFound(),
			},
		};
	}

	/**
	 * @param array<string, mixed> $server
	 * @return array<string, string>
	 */
	private static function errorsOf(array $server): array {
		$errors = [];
		/** @var mixed $list */
		$list = $server['errors'] ?? [];
		if (is_array($list)) {
			/** @var mixed $message */
			foreach ($list as $field => $message) {
				$errors[(string)$field] = is_string($message) ? $message : 'invalid';
			}
		}
		return $errors;
	}

	/**
	 * @param Http::STATUS_* $status
	 * @param array<string, mixed> $data a Serializer row
	 * @return DataResponse<Http::STATUS_*, array<string, mixed>, array<string, string>>
	 */
	private static function entity(int $status, array $data): DataResponse {
		/** @var mixed $version */
		$version = $data['version'] ?? 0;
		return new DataResponse($data, $status, ['ETag' => '"' . (is_int($version) ? $version : 0) . '"']);
	}

	/**
	 * The answer to a photo file that could not be written.
	 *
	 * @return DataResponse<Http::STATUS_INSUFFICIENT_STORAGE|Http::STATUS_LOCKED, TripbookError, array{}>
	 */
	public static function fileNotWritable(QuotaExceeded|FileLocked $failure): DataResponse {
		return $failure instanceof QuotaExceeded
			? self::error(Http::STATUS_INSUFFICIENT_STORAGE, ['storage' => 'is full'])
			: self::error(Http::STATUS_LOCKED, ['file' => 'is locked, try again later']);
	}

	/** @return DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}> */
	public static function notFound(): DataResponse {
		return self::error(Http::STATUS_NOT_FOUND, ['id' => 'not found']);
	}

	/**
	 * @template S of Http::STATUS_*
	 * @param S $status
	 * @param array<string, string> $errors
	 * @return DataResponse<S, TripbookError, array{}>
	 */
	public static function error(int $status, array $errors): DataResponse {
		$message = implode('; ', array_map(static fn (string $field, string $error): string => $field . ' ' . $error, array_keys($errors), $errors));
		return new DataResponse(['message' => $message, 'errors' => $errors], $status);
	}

	/**
	 * Raw check of integer query parameters: the framework casts "abc" or "1.5" silently before
	 * enforcing the documented ranges. Returns the errors, empty when all are integers.
	 *
	 * @param list<string> $names
	 * @return array<string, string>
	 */
	public function integerErrors(IRequest $request, array $names): array {
		$params = $request->getParams();
		$errors = [];
		foreach ($names as $name) {
			/** @var mixed $raw */
			$raw = $params[$name] ?? null;
			if ($raw !== null && !is_int($raw) && !(is_string($raw) && preg_match('/^-?\d{1,18}\z/', $raw) === 1)) {
				$errors[$name] = 'must be an integer';
			}
		}
		return $errors;
	}

	/** @psalm-suppress MixedPropertyFetch every syncable entity has a deleted flag */
	private static function isDeleted(object $row): bool {
		return (bool)$row->deleted;
	}
}
