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
use OCA\Tripbook\Service\TripChecklists;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * REST API for per-trip checklists / packing lists and reusable user checklist templates.
 *
 * @psalm-import-type TripbookChecklistItem from ResponseDefinitions
 * @psalm-import-type TripbookChecklistTemplateItem from ResponseDefinitions
 * @psalm-import-type TripbookChecklistTemplate from ResponseDefinitions
 * @psalm-import-type TripbookChecklistApplyResult from ResponseDefinitions
 * @psalm-import-type TripbookError from ResponseDefinitions
 *
 * @psalm-suppress UnusedClass routed by the framework (#[ApiRoute])
 */
final class TripChecklistController extends OCSController {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		IRequest $request,
		private readonly CurrentUser $currentUser,
		private readonly TripChecklists $checklists,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List checklist items of a trip
	 *
	 * @param string $id Trip id
	 * @return DataResponse<Http::STATUS_OK, list<TripbookChecklistItem>, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Checklist items in order
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/trips/{id}/checklist')]
	public function index(string $id): DataResponse {
		try {
			return new DataResponse($this->checklists->listItems($this->currentUser->id(), $id));
		} catch (NotFound) {
			return RestEntities::notFound();
		}
	}

	/**
	 * Add a checklist item to a trip
	 *
	 * @param string $id Trip id
	 * @param string $label Item text
	 * @param string $category Optional category name
	 * @param int $quantity Item quantity (1..999)
	 * @param ?int $position Optional manual position
	 * @return DataResponse<Http::STATUS_CREATED, TripbookChecklistItem, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 201: Created checklist item
	 * 400: Invalid fields
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/trips/{id}/checklist')]
	public function create(
		string $id,
		string $label = '',
		string $category = '',
		int $quantity = 1,
		?int $position = null,
	): DataResponse {
		try {
			return new DataResponse(
				$this->checklists->createItem($this->currentUser->id(), $id, $label, $category, $quantity, $position),
				Http::STATUS_CREATED,
			);
		} catch (NotFound) {
			return RestEntities::notFound();
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		}
	}

	/**
	 * Update a checklist item of a trip
	 *
	 * @param string $id Trip id
	 * @param string $itemId Checklist item id
	 * @param ?string $label Updated item text
	 * @param ?string $category Updated category name
	 * @param ?int $quantity Updated quantity (1..999)
	 * @param ?bool $checked Whether the item is checked off
	 * @param ?int $position Updated position
	 * @return DataResponse<Http::STATUS_OK, TripbookChecklistItem, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Updated checklist item
	 * 400: Invalid fields
	 * 404: Unknown, deleted or other user's trip or item
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/trips/{id}/checklist/{itemId}')]
	public function update(
		string $id,
		string $itemId,
		?string $label = null,
		?string $category = null,
		?int $quantity = null,
		?bool $checked = null,
		?int $position = null,
	): DataResponse {
		$changes = [];
		if ($label !== null) {
			$changes['label'] = $label;
		}
		if ($category !== null) {
			$changes['category'] = $category;
		}
		if ($quantity !== null) {
			$changes['quantity'] = $quantity;
		}
		if ($checked !== null) {
			$changes['checked'] = $checked;
		}
		if ($position !== null) {
			$changes['position'] = $position;
		}

		try {
			return new DataResponse($this->checklists->updateItem($this->currentUser->id(), $id, $itemId, $changes));
		} catch (NotFound) {
			return RestEntities::notFound();
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		}
	}

	/**
	 * Delete a checklist item from a trip
	 *
	 * @param string $id Trip id
	 * @param string $itemId Checklist item id
	 * @return DataResponse<Http::STATUS_OK, array{id: string}, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Item deleted
	 * 404: Unknown, deleted or other user's trip or item
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/trips/{id}/checklist/{itemId}')]
	public function destroy(string $id, string $itemId): DataResponse {
		try {
			$this->checklists->deleteItem($this->currentUser->id(), $id, $itemId);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
		return new DataResponse(['id' => $itemId]);
	}

	/**
	 * Append a batch of items (e.g. from a template) to a trip checklist, skipping duplicates
	 *
	 * @param string $id Trip id
	 * @param list<TripbookChecklistTemplateItem> $items Items to append
	 * @return DataResponse<Http::STATUS_CREATED, TripbookChecklistApplyResult, array{}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 201: Items added and full updated checklist
	 * 400: Invalid items payload
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/trips/{id}/checklist/apply')]
	public function apply(string $id, array $items = []): DataResponse {
		try {
			return new DataResponse(
				$this->checklists->applyItems($this->currentUser->id(), $id, $items),
				Http::STATUS_CREATED,
			);
		} catch (NotFound) {
			return RestEntities::notFound();
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		}
	}

	/**
	 * Delete all checked items from a trip checklist
	 *
	 * @param string $id Trip id
	 * @return DataResponse<Http::STATUS_OK, array{removed: int}, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Number of removed items
	 * 404: Unknown, deleted or other user's trip
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/trips/{id}/checklist/clear-checked')]
	public function clearChecked(string $id): DataResponse {
		try {
			$removed = $this->checklists->clearChecked($this->currentUser->id(), $id);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
		return new DataResponse(['removed' => $removed]);
	}

	/**
	 * List the user's saved checklist templates
	 *
	 * @return DataResponse<Http::STATUS_OK, list<TripbookChecklistTemplate>, array{}>
	 *
	 * 200: Saved checklist templates
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/checklist-templates')]
	public function listTemplates(): DataResponse {
		return new DataResponse($this->checklists->listTemplates($this->currentUser->id()));
	}

	/**
	 * Save a reusable checklist template
	 *
	 * @param string $name Template name
	 * @param list<TripbookChecklistTemplateItem> $items Template items
	 * @return DataResponse<Http::STATUS_CREATED, TripbookChecklistTemplate, array{}>|DataResponse<Http::STATUS_BAD_REQUEST, TripbookError, array{}>
	 *
	 * 201: Created template
	 * 400: Invalid name or items
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/checklist-templates')]
	public function createTemplate(string $name = '', array $items = []): DataResponse {
		try {
			return new DataResponse(
				$this->checklists->createTemplate($this->currentUser->id(), $name, $items),
				Http::STATUS_CREATED,
			);
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		}
	}

	/**
	 * Delete a saved checklist template
	 *
	 * @param string $id Template id
	 * @return DataResponse<Http::STATUS_OK, array{id: string}, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Template deleted
	 * 404: Unknown or other user's template
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/checklist-templates/{id}')]
	public function destroyTemplate(string $id): DataResponse {
		try {
			$this->checklists->deleteTemplate($this->currentUser->id(), $id);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
		return new DataResponse(['id' => $id]);
	}
}
