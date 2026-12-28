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
 * All writes go through EntityWriter so changes are versioned and visible in `/sync/pull`.
 * Limits: `label` 1..200 chars, `category` 0..64 chars, `quantity` 1..999, up to 500 live
 * items per trip, template `name` 1..120 chars, up to 200 items per template and 50 live
 * templates per user.
 *
 * @psalm-import-type TripbookChecklistItem from ResponseDefinitions
 * @psalm-import-type TripbookChecklistTemplateItem from ResponseDefinitions
 * @psalm-import-type TripbookChecklistTemplate from ResponseDefinitions
 * @psalm-import-type TripbookChecklistApplyResult from ResponseDefinitions
 * @psalm-import-type TripbookDeleted from ResponseDefinitions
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
	 * @param string $label Item text (1..200 characters)
	 * @param string $category Optional category name (0..64 characters)
	 * @param int $quantity Item quantity (1..999)
	 * @param ?int $position Optional manual position (>= 0)
	 * @return DataResponse<Http::STATUS_CREATED, TripbookChecklistItem, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 201: Created checklist item; `ETag` is its sync version
	 * 400: Invalid fields or 500-item per-trip limit exceeded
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
			$item = $this->checklists->createItem($this->currentUser->id(), $id, $label, $category, $quantity, $position);
			return new DataResponse($item, Http::STATUS_CREATED, ['ETag' => '"' . $item['version'] . '"']);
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
	 * @param ?string $label Updated item text (1..200 characters)
	 * @param ?string $category Updated category name (0..64 characters)
	 * @param ?int $quantity Updated quantity (1..999)
	 * @param ?bool $checked Whether the item is checked off
	 * @param ?int $position Updated position (>= 0)
	 * @return DataResponse<Http::STATUS_OK, TripbookChecklistItem, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Updated checklist item; `ETag` is its sync version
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
			$item = $this->checklists->updateItem($this->currentUser->id(), $id, $itemId, $changes);
			return new DataResponse($item, Http::STATUS_OK, ['ETag' => '"' . $item['version'] . '"']);
		} catch (NotFound) {
			return RestEntities::notFound();
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		}
	}

	/**
	 * Delete a checklist item from a trip (soft-deleted tombstone for sync)
	 *
	 * @param string $id Trip id
	 * @param string $itemId Checklist item id
	 * @return DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Item deleted; `version` is the deletion version
	 * 404: Unknown, deleted or other user's trip or item
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/trips/{id}/checklist/{itemId}')]
	public function destroy(string $id, string $itemId): DataResponse {
		try {
			$version = $this->checklists->deleteItem($this->currentUser->id(), $id, $itemId);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
		return new DataResponse(['id' => $itemId, 'version' => $version]);
	}

	/**
	 * Append a batch of items (e.g. from a template) to a trip checklist, skipping duplicates
	 *
	 * @param string $id Trip id
	 * @param list<TripbookChecklistTemplateItem> $items Items to append (1..200)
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
	 * Soft-delete all checked items from a trip checklist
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
	 * @param string $name Template name (1..120 characters)
	 * @param list<TripbookChecklistTemplateItem> $items Template items (1..200)
	 * @return DataResponse<Http::STATUS_CREATED, TripbookChecklistTemplate, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST, TripbookError, array{}>
	 *
	 * 201: Created template; `ETag` is its sync version
	 * 400: Invalid name/items or 50-template per-user limit exceeded
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/checklist-templates')]
	public function createTemplate(string $name = '', array $items = []): DataResponse {
		try {
			$template = $this->checklists->createTemplate($this->currentUser->id(), $name, $items);
			return new DataResponse($template, Http::STATUS_CREATED, ['ETag' => '"' . $template['version'] . '"']);
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		}
	}

	/**
	 * Update a saved checklist template
	 *
	 * @param string $id Template id
	 * @param ?string $name Updated template name (1..120 characters)
	 * @param ?list<TripbookChecklistTemplateItem> $items Updated template items (0..200)
	 * @return DataResponse<Http::STATUS_OK, TripbookChecklistTemplate, array{ETag: string}>|DataResponse<Http::STATUS_BAD_REQUEST|Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Updated template; `ETag` is its sync version
	 * 400: Invalid name or items
	 * 404: Unknown, deleted or other user's template
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/checklist-templates/{id}')]
	public function updateTemplate(string $id, ?string $name = null, ?array $items = null): DataResponse {
		$changes = [];
		if ($name !== null) {
			$changes['name'] = $name;
		}
		if ($items !== null) {
			$changes['items'] = $items;
		}

		try {
			$template = $this->checklists->updateTemplate($this->currentUser->id(), $id, $changes);
			return new DataResponse($template, Http::STATUS_OK, ['ETag' => '"' . $template['version'] . '"']);
		} catch (NotFound) {
			return RestEntities::notFound();
		} catch (ValidationFailed $e) {
			return RestEntities::error(Http::STATUS_BAD_REQUEST, $e->errors);
		}
	}

	/**
	 * Delete a saved checklist template (soft-deleted tombstone for sync)
	 *
	 * @param string $id Template id
	 * @return DataResponse<Http::STATUS_OK, TripbookDeleted, array{}>|DataResponse<Http::STATUS_NOT_FOUND, TripbookError, array{}>
	 *
	 * 200: Template deleted; `version` is the deletion version
	 * 404: Unknown, deleted or other user's template
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/checklist-templates/{id}')]
	public function destroyTemplate(string $id): DataResponse {
		try {
			$version = $this->checklists->deleteTemplate($this->currentUser->id(), $id);
		} catch (NotFound) {
			return RestEntities::notFound();
		}
		return new DataResponse(['id' => $id, 'version' => $version]);
	}
}
