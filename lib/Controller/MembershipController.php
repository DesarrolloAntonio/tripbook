<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Controller;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Db\MembershipRepository;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\RestEntities;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\Serializer;
use OCA\Tripbook\Sync\Uuid;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * REST API for memberships (a place in a collection). A membership is immutable: it is
 * created and deleted, never updated, so there is no PUT.
 *
 * Fields of the JSON body on create: placeId and collectionId (both required).
 *
 * @psalm-import-type TripbookSyncMembership from ResponseDefinitions
 * @psalm-import-type TripbookDeleted from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class MembershipController extends OCSController {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly RestEntities $rest,
		private readonly CurrentUser $currentUser,
		private readonly MembershipRepository $memberships,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List memberships
	 *
	 * Live memberships of the user in creation order.
	 *
	 * @param ?string $placeId Only memberships of this place
	 * @param ?string $collectionId Only memberships in this collection
	 * @param int<1, 500> $limit Page size
	 * @param int<0, max> $offset Memberships to skip
	 * @return DataResponse<Http::STATUS_OK, list<TripbookSyncMembership>, array{}>|DataResponse<Http::STATUS_BAD_REQUEST, TripbookError, array{}>
	 *
	 * 200: The page of memberships
	 * 400: A filter or paging parameter is invalid
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/memberships')]
	public function index(?string $placeId = null, ?string $collectionId = null, int $limit = 200, int $offset = 0): DataResponse {
		$errors = $this->rest->integerErrors($this->request, ['limit', 'offset']);
		foreach (['placeId' => $placeId, 'collectionId' => $collectionId] as $name => $value) {
			if ($value !== null && !Uuid::isV7($value)) {
				$errors[$name] = 'must be a lowercase UUID v7';
			}
		}
		if ($errors !== []) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $errors);
		}
		/** @var list<TripbookSyncMembership> $rows Serializer rows have the documented shape */
		$rows = array_map(Serializer::toArray(...), $this->memberships->search($this->currentUser->id(), $placeId, $collectionId, $limit, $offset));
		return new DataResponse($rows);
	}

	/**
	 * Get a membership
	 *
	 * @param string $id Membership id
	 * @return DataResponse<Http::STATUS_OK, TripbookSyncMembership, array{ETag: string}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: The membership; `ETag` is its version
	 * 404: Unknown, deleted or other user's membership
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/memberships/{id}')]
	public function show(string $id): DataResponse {
		/** @var DataResponse<Http::STATUS_OK, TripbookSyncMembership, array{ETag: string}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}> */
		return $this->rest->show($this->memberships, $id);
	}

	/**
	 * Add a place to a collection
	 *
	 * The body is `placeId` and `collectionId`; `id` is optional (a lowercase UUID v7).
	 *
	 * @return DataResponse<Http::STATUS_CREATED|Http::STATUS_CONFLICT, TripbookSyncMembership, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 201: Created; `ETag` is its version
	 * 400: Invalid field or id; `errors` names the fields
	 * 404: The place or the collection does not exist (or is deleted, or is another user's), or the id belongs to another user
	 * 409: The place is already in the collection, or the id already exists; the body is the existing membership
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/memberships')]
	public function create(): DataResponse {
		/** @var DataResponse<Http::STATUS_CREATED|Http::STATUS_CONFLICT, TripbookSyncMembership, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}> */
		return $this->rest->create(EntityType::Membership->value, $this->memberships, $this->request);
	}

	/**
	 * Remove a place from a collection
	 *
	 * @param string $id Membership id
	 * @return DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Deleted; `version` is the version of the deletion
	 * 404: Unknown, already deleted or other user's membership
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/memberships/{id}')]
	public function destroy(string $id): DataResponse {
		/** @var DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}> */
		return $this->rest->delete(EntityType::Membership->value, $this->memberships, $id);
	}
}
