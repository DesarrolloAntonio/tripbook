<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\ChecklistItem;
use OCA\Tripbook\Db\ChecklistItemRepository;
use OCA\Tripbook\Db\ChecklistTemplate;
use OCA\Tripbook\Db\ChecklistTemplateRepository;
use OCA\Tripbook\Db\TripRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\ChecklistItemGuard;
use OCA\Tripbook\Sync\ChecklistTemplateGuard;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Serializer;
use OCA\Tripbook\Sync\Uuid;
use OCA\Tripbook\Sync\Validator\ChecklistItemValidator;
use OCA\Tripbook\Sync\Validator\ChecklistTemplateValidator;

/**
 * Manages per-trip checklists / packing lists and reusable user checklist templates.
 *
 * Every mutation flows through EntityWriter so REST and `/sync/push` share one validation,
 * versioning and tombstoning path.
 *
 * @psalm-import-type TripbookChecklistItem from ResponseDefinitions
 * @psalm-import-type TripbookChecklistTemplateItem from ResponseDefinitions
 * @psalm-import-type TripbookChecklistTemplate from ResponseDefinitions
 * @psalm-import-type TripbookChecklistApplyResult from ResponseDefinitions
 */
final class TripChecklists {
	public const int MAX_LABEL_LENGTH = ChecklistItemValidator::MAX_LABEL_LENGTH;
	public const int MAX_CATEGORY_LENGTH = ChecklistItemValidator::MAX_CATEGORY_LENGTH;
	public const int MAX_QUANTITY = ChecklistItemValidator::MAX_QUANTITY;
	public const int MAX_TEMPLATE_NAME_LENGTH = ChecklistTemplateValidator::MAX_NAME_LENGTH;
	public const int MAX_BATCH_ITEMS = ChecklistTemplateValidator::MAX_ITEMS;
	public const int MAX_ITEMS_PER_TRIP = ChecklistItemGuard::MAX_ITEMS_PER_TRIP;
	public const int MAX_TEMPLATES_PER_USER = ChecklistTemplateGuard::MAX_TEMPLATES_PER_USER;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
		private readonly ChecklistItemRepository $items,
		private readonly ChecklistTemplateRepository $templates,
		private readonly EntityWriter $writer,
	) {
	}

	/**
	 * @return list<TripbookChecklistItem>
	 * @throws NotFound
	 */
	public function listItems(string $userId, string $tripId): array {
		$this->requireLiveTrip($userId, $tripId);
		return array_map(self::itemToArray(...), $this->items->findLiveByTrip($userId, $tripId));
	}

	/**
	 * @return TripbookChecklistItem
	 * @throws NotFound|ValidationFailed
	 */
	public function createItem(
		string $userId,
		string $tripId,
		string $label,
		string $category = '',
		int $quantity = 1,
		?int $position = null,
	): array {
		$this->requireLiveTrip($userId, $tripId);
		$existing = $this->items->findLiveByTrip($userId, $tripId);
		$nextPos = $existing === [] ? 0 : (max(array_map(static fn (ChecklistItem $item): int => $item->position, $existing)) + 1);

		$result = $this->writer->apply($userId, new Mutation(
			EntityType::ChecklistItem->value,
			Uuid::v7(),
			Mutation::UPSERT,
			null,
			[
				'tripId' => $tripId,
				'label' => $label,
				'category' => $category,
				'quantity' => $quantity,
				'position' => $position ?? $nextPos,
			],
		), true);

		/** @var TripbookChecklistItem */
		return self::unwrapEntity($result);
	}

	/**
	 * @param array{label?: string, category?: string, quantity?: int, checked?: bool, position?: int} $changes
	 * @return TripbookChecklistItem
	 * @throws NotFound|ValidationFailed
	 */
	public function updateItem(string $userId, string $tripId, string $itemId, array $changes): array {
		$this->requireLiveTrip($userId, $tripId);
		$current = $this->items->findOwnedInTrip($userId, $tripId, $itemId);
		if ($current === null) {
			throw new NotFound('Checklist item not found');
		}

		$result = $this->writer->apply($userId, new Mutation(
			EntityType::ChecklistItem->value,
			$itemId,
			Mutation::UPSERT,
			$current->version,
			$changes,
		), true);

		/** @var TripbookChecklistItem */
		return self::unwrapEntity($result);
	}

	/**
	 * Soft-deletes a checklist item and returns the tombstone version.
	 *
	 * @throws NotFound
	 */
	public function deleteItem(string $userId, string $tripId, string $itemId): int {
		$this->requireLiveTrip($userId, $tripId);
		$current = $this->items->findOwnedInTrip($userId, $tripId, $itemId);
		if ($current === null) {
			throw new NotFound('Checklist item not found');
		}

		$result = $this->writer->apply($userId, new Mutation(
			EntityType::ChecklistItem->value,
			$itemId,
			Mutation::DELETE,
			null,
			[],
		));
		return $result->version ?? $current->version;
	}

	/**
	 * Appends items from a template or list, skipping entries that already exist (same category
	 * and label, case-insensitive). Each added item goes through EntityWriter.
	 *
	 * @param list<mixed> $rawItems
	 * @return TripbookChecklistApplyResult
	 * @throws NotFound|ValidationFailed
	 */
	public function applyItems(string $userId, string $tripId, array $rawItems): array {
		$this->requireLiveTrip($userId, $tripId);
		$validated = self::validateBatch($rawItems);
		$existing = $this->items->findLiveByTrip($userId, $tripId);

		$seen = [];
		$nextPos = 0;
		foreach ($existing as $item) {
			$seen[self::dedupKey($item->category, $item->label)] = true;
			$nextPos = max($nextPos, $item->position + 1);
		}

		$added = 0;
		foreach ($validated as $entry) {
			$key = self::dedupKey($entry['category'], $entry['label']);
			if (isset($seen[$key])) {
				continue;
			}
			if (count($existing) + $added >= self::MAX_ITEMS_PER_TRIP) {
				break;
			}
			$seen[$key] = true;
			$result = $this->writer->apply($userId, new Mutation(
				EntityType::ChecklistItem->value,
				Uuid::v7(),
				Mutation::UPSERT,
				null,
				[
					'tripId' => $tripId,
					'label' => $entry['label'],
					'category' => $entry['category'],
					'quantity' => $entry['quantity'],
					'position' => $nextPos++,
				],
			), true);
			if ($result->status === ApplyResult::APPLIED) {
				$added++;
			}
		}

		return [
			'added' => $added,
			'items' => array_map(self::itemToArray(...), $this->items->findLiveByTrip($userId, $tripId)),
		];
	}

	/**
	 * Soft-deletes all checked items of the trip through EntityWriter and returns how many were removed.
	 *
	 * @throws NotFound
	 */
	public function clearChecked(string $userId, string $tripId): int {
		$this->requireLiveTrip($userId, $tripId);
		$removed = 0;
		foreach ($this->items->findLiveByTrip($userId, $tripId) as $item) {
			if ($item->checked) {
				$result = $this->writer->apply($userId, new Mutation(
					EntityType::ChecklistItem->value,
					$item->id,
					Mutation::DELETE,
					null,
					[],
				));
				if ($result->status === ApplyResult::APPLIED) {
					$removed++;
				}
			}
		}
		return $removed;
	}

	/** @return list<TripbookChecklistTemplate> */
	public function listTemplates(string $userId): array {
		return array_map(self::templateToArray(...), $this->templates->findAllLiveSorted($userId));
	}

	/**
	 * @param list<mixed> $rawItems
	 * @return TripbookChecklistTemplate
	 * @throws ValidationFailed
	 */
	public function createTemplate(string $userId, string $name, array $rawItems): array {
		$validated = self::validateBatch($rawItems);
		$result = $this->writer->apply($userId, new Mutation(
			EntityType::ChecklistTemplate->value,
			Uuid::v7(),
			Mutation::UPSERT,
			null,
			[
				'name' => $name,
				'items' => $validated,
			],
		), true);

		try {
			/** @var TripbookChecklistTemplate */
			return self::unwrapEntity($result);
		} catch (NotFound) {
			throw new ValidationFailed(['name' => 'could not create template']);
		}
	}

	/**
	 * @param array{name?: mixed, items?: mixed} $changes
	 * @return TripbookChecklistTemplate
	 * @throws NotFound|ValidationFailed
	 */
	public function updateTemplate(string $userId, string $templateId, array $changes): array {
		$current = $this->templates->findOwned($userId, $templateId);
		if ($current === null || $current->deleted) {
			throw new NotFound('Checklist template not found');
		}

		$result = $this->writer->apply($userId, new Mutation(
			EntityType::ChecklistTemplate->value,
			$templateId,
			Mutation::UPSERT,
			$current->version,
			$changes,
		), true);

		/** @var TripbookChecklistTemplate */
		return self::unwrapEntity($result);
	}

	/**
	 * Soft-deletes a saved checklist template and returns the tombstone version.
	 *
	 * @throws NotFound
	 */
	public function deleteTemplate(string $userId, string $templateId): int {
		$current = $this->templates->findOwned($userId, $templateId);
		if ($current === null || $current->deleted) {
			throw new NotFound('Checklist template not found');
		}
		$result = $this->writer->apply($userId, new Mutation(
			EntityType::ChecklistTemplate->value,
			$templateId,
			Mutation::DELETE,
			null,
			[],
		));
		return $result->version ?? $current->version;
	}

	/** @throws NotFound */
	private function requireLiveTrip(string $userId, string $tripId): void {
		$trip = $this->trips->findOwned($userId, $tripId);
		if ($trip === null || $trip->deleted) {
			throw new NotFound('Trip not found');
		}
	}

	/**
	 * @return array{0: string, 1: string, 2: int}
	 * @throws ValidationFailed
	 */
	public static function validateItemFields(string $label, string $category, int $quantity): array {
		$errors = [];
		$cleanLabel = trim($label);
		if ($cleanLabel === '' || mb_strlen($cleanLabel) > self::MAX_LABEL_LENGTH) {
			$errors['label'] = 'must be between 1 and ' . self::MAX_LABEL_LENGTH . ' characters';
		}
		$cleanCategory = trim($category);
		if (mb_strlen($cleanCategory) > self::MAX_CATEGORY_LENGTH) {
			$errors['category'] = 'must be at most ' . self::MAX_CATEGORY_LENGTH . ' characters';
		}
		if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
			$errors['quantity'] = 'must be between 1 and ' . self::MAX_QUANTITY;
		}
		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return [$cleanLabel, $cleanCategory, $quantity];
	}

	/**
	 * @param list<mixed> $rawItems
	 * @return list<TripbookChecklistTemplateItem>
	 * @throws ValidationFailed
	 */
	public static function validateBatch(array $rawItems): array {
		if ($rawItems === [] || count($rawItems) > self::MAX_BATCH_ITEMS) {
			throw new ValidationFailed(['items' => 'must contain between 1 and ' . self::MAX_BATCH_ITEMS . ' items']);
		}
		$result = [];
		foreach ($rawItems as $index => $entry) {
			if (!is_array($entry)) {
				throw new ValidationFailed(["items.$index" => 'must be an object']);
			}
			/** @var mixed $rawLabel */
			$rawLabel = $entry['label'] ?? null;
			/** @var mixed $rawCategory */
			$rawCategory = $entry['category'] ?? '';
			/** @var mixed $rawQuantity */
			$rawQuantity = $entry['quantity'] ?? 1;
			if (!is_string($rawLabel) || !is_string($rawCategory) || !is_int($rawQuantity)) {
				throw new ValidationFailed(["items.$index" => 'has invalid field types']);
			}
			[$cleanLabel, $cleanCategory, $cleanQuantity] = self::validateItemFields($rawLabel, $rawCategory, $rawQuantity);
			$result[] = [
				'category' => $cleanCategory,
				'label' => $cleanLabel,
				'quantity' => $cleanQuantity,
			];
		}
		return $result;
	}

	private static function dedupKey(string $category, string $label): string {
		return mb_strtolower(trim($category)) . "\0" . mb_strtolower(trim($label));
	}

	/**
	 * @return array<string, mixed>
	 * @throws NotFound|ValidationFailed
	 */
	private static function unwrapEntity(ApplyResult $result): array {
		if ($result->status === ApplyResult::APPLIED && is_array($result->server)) {
			return $result->server;
		}
		if ($result->reason === ApplyResult::REASON_VALIDATION) {
			/** @var array<string, string> $errors */
			$errors = is_array($result->server) && is_array($result->server['errors'] ?? null)
				? $result->server['errors']
				: ['fields' => 'invalid'];
			throw new ValidationFailed($errors);
		}
		throw new NotFound('Entity not found');
	}

	/** @return TripbookChecklistItem */
	private static function itemToArray(ChecklistItem $item): array {
		/** @var TripbookChecklistItem */
		return Serializer::toArray($item);
	}

	/** @return TripbookChecklistTemplate */
	private static function templateToArray(ChecklistTemplate $template): array {
		/** @var TripbookChecklistTemplate */
		return Serializer::toArray($template);
	}
}
