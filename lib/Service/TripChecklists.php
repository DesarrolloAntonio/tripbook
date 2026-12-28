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
use OCA\Tripbook\Sync\Uuid;

/**
 * Manages per-trip checklists / packing lists and reusable user checklist templates.
 *
 * @psalm-import-type TripbookChecklistItem from ResponseDefinitions
 * @psalm-import-type TripbookChecklistTemplateItem from ResponseDefinitions
 * @psalm-import-type TripbookChecklistTemplate from ResponseDefinitions
 * @psalm-import-type TripbookChecklistApplyResult from ResponseDefinitions
 */
final class TripChecklists {
	public const int MAX_LABEL_LENGTH = 200;
	public const int MAX_CATEGORY_LENGTH = 64;
	public const int MAX_QUANTITY = 999;
	public const int MAX_TEMPLATE_NAME_LENGTH = 120;
	public const int MAX_BATCH_ITEMS = 200;
	public const int MAX_ITEMS_PER_TRIP = 500;
	public const int MAX_TEMPLATES_PER_USER = 50;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly TripRepository $trips,
		private readonly ChecklistItemRepository $items,
		private readonly ChecklistTemplateRepository $templates,
	) {
	}

	/**
	 * @return list<TripbookChecklistItem>
	 * @throws NotFound
	 */
	public function listItems(string $userId, string $tripId): array {
		$this->requireLiveTrip($userId, $tripId);
		return array_map(self::itemToArray(...), $this->items->findByTrip($userId, $tripId));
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
		$existing = $this->items->findByTrip($userId, $tripId);
		if (count($existing) >= self::MAX_ITEMS_PER_TRIP) {
			throw new ValidationFailed(['items' => 'trip checklist cannot have more than ' . self::MAX_ITEMS_PER_TRIP . ' items']);
		}

		[$cleanLabel, $cleanCategory, $cleanQuantity] = self::validateItemFields($label, $category, $quantity);
		$nextPos = $existing === [] ? 0 : (max(array_map(static fn (ChecklistItem $item): int => $item->position, $existing)) + 1);
		$finalPos = $position ?? $nextPos;
		if ($finalPos < 0) {
			throw new ValidationFailed(['position' => 'must be >= 0']);
		}

		$item = new ChecklistItem();
		$item->id = Uuid::v7();
		$item->userId = $userId;
		$item->tripId = $tripId;
		$item->label = $cleanLabel;
		$item->category = $cleanCategory;
		$item->quantity = $cleanQuantity;
		$item->checked = false;
		$item->position = $finalPos;
		$item->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		$this->items->insert($item);
		return self::itemToArray($item);
	}

	/**
	 * @param array{label?: string, category?: string, quantity?: int, checked?: bool, position?: int} $changes
	 * @return TripbookChecklistItem
	 * @throws NotFound|ValidationFailed
	 */
	public function updateItem(string $userId, string $tripId, string $itemId, array $changes): array {
		$this->requireLiveTrip($userId, $tripId);
		$item = $this->items->findOwned($userId, $tripId, $itemId);
		if ($item === null) {
			throw new NotFound('Checklist item not found');
		}

		$label = $changes['label'] ?? $item->label;
		$category = $changes['category'] ?? $item->category;
		$quantity = $changes['quantity'] ?? $item->quantity;
		[$cleanLabel, $cleanCategory, $cleanQuantity] = self::validateItemFields($label, $category, $quantity);

		$item->label = $cleanLabel;
		$item->category = $cleanCategory;
		$item->quantity = $cleanQuantity;
		if (array_key_exists('checked', $changes)) {
			$item->checked = $changes['checked'];
		}
		if (array_key_exists('position', $changes)) {
			if ($changes['position'] < 0) {
				throw new ValidationFailed(['position' => 'must be >= 0']);
			}
			$item->position = $changes['position'];
		}

		$this->items->update($item);
		return self::itemToArray($item);
	}

	/** @throws NotFound */
	public function deleteItem(string $userId, string $tripId, string $itemId): void {
		$this->requireLiveTrip($userId, $tripId);
		$item = $this->items->findOwned($userId, $tripId, $itemId);
		if ($item === null) {
			throw new NotFound('Checklist item not found');
		}
		$this->items->delete($item);
	}

	/**
	 * Appends items from a template or list, skipping entries that already exist (same category and label, case-insensitive).
	 *
	 * @param list<mixed> $rawItems
	 * @return TripbookChecklistApplyResult
	 * @throws NotFound|ValidationFailed
	 */
	public function applyItems(string $userId, string $tripId, array $rawItems): array {
		$this->requireLiveTrip($userId, $tripId);
		$validated = self::validateBatch($rawItems);
		$existing = $this->items->findByTrip($userId, $tripId);

		$seen = [];
		$nextPos = 0;
		foreach ($existing as $item) {
			$seen[self::dedupKey($item->category, $item->label)] = true;
			$nextPos = max($nextPos, $item->position + 1);
		}

		$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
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
			$item = new ChecklistItem();
			$item->id = Uuid::v7();
			$item->userId = $userId;
			$item->tripId = $tripId;
			$item->label = $entry['label'];
			$item->category = $entry['category'];
			$item->quantity = $entry['quantity'];
			$item->checked = false;
			$item->position = $nextPos++;
			$item->createdAt = $now;
			$this->items->insert($item);
			$added++;
		}

		return [
			'added' => $added,
			'items' => array_map(self::itemToArray(...), $this->items->findByTrip($userId, $tripId)),
		];
	}

	/**
	 * Removes all checked items of the trip and returns how many were removed.
	 *
	 * @throws NotFound
	 */
	public function clearChecked(string $userId, string $tripId): int {
		$this->requireLiveTrip($userId, $tripId);
		$removed = 0;
		foreach ($this->items->findByTrip($userId, $tripId) as $item) {
			if ($item->checked) {
				$this->items->delete($item);
				$removed++;
			}
		}
		return $removed;
	}

	/** @return list<TripbookChecklistTemplate> */
	public function listTemplates(string $userId): array {
		return array_map(self::templateToArray(...), $this->templates->findAllOwned($userId));
	}

	/**
	 * @param list<mixed> $rawItems
	 * @return TripbookChecklistTemplate
	 * @throws ValidationFailed
	 */
	public function createTemplate(string $userId, string $name, array $rawItems): array {
		$cleanName = trim($name);
		if ($cleanName === '' || mb_strlen($cleanName) > self::MAX_TEMPLATE_NAME_LENGTH) {
			throw new ValidationFailed(['name' => 'must be between 1 and ' . self::MAX_TEMPLATE_NAME_LENGTH . ' characters']);
		}
		if (count($this->templates->findAllOwned($userId)) >= self::MAX_TEMPLATES_PER_USER) {
			throw new ValidationFailed(['templates' => 'cannot have more than ' . self::MAX_TEMPLATES_PER_USER . ' templates']);
		}

		$validated = self::validateBatch($rawItems);
		$template = new ChecklistTemplate();
		$template->id = Uuid::v7();
		$template->userId = $userId;
		$template->name = $cleanName;
		$template->items = json_encode($validated, JSON_THROW_ON_ERROR);
		$template->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		$this->templates->insert($template);
		return self::templateToArray($template);
	}

	/** @throws NotFound */
	public function deleteTemplate(string $userId, string $templateId): void {
		$template = $this->templates->findOwned($userId, $templateId);
		if ($template === null) {
			throw new NotFound('Checklist template not found');
		}
		$this->templates->delete($template);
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
		return mb_strtolower($category) . "\0" . mb_strtolower($label);
	}

	/** @return TripbookChecklistItem */
	private static function itemToArray(ChecklistItem $item): array {
		return [
			'id' => $item->id,
			'tripId' => $item->tripId,
			'category' => $item->category,
			'label' => $item->label,
			'quantity' => $item->quantity,
			'checked' => $item->checked,
			'position' => $item->position,
			'createdAt' => $item->createdAt->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM),
		];
	}

	/** @return TripbookChecklistTemplate */
	private static function templateToArray(ChecklistTemplate $template): array {
		/** @var mixed $decoded */
		$decoded = json_decode($template->items, true);
		/** @var list<TripbookChecklistTemplateItem> $items */
		$items = [];
		if (is_array($decoded)) {
			/** @var mixed $entry */
			foreach ($decoded as $entry) {
				if (!is_array($entry)) {
					continue;
				}
				/** @var mixed $label */
				$label = $entry['label'] ?? null;
				if (!is_string($label)) {
					continue;
				}
				/** @var mixed $category */
				$category = $entry['category'] ?? '';
				/** @var mixed $quantity */
				$quantity = $entry['quantity'] ?? 1;
				$items[] = [
					'category' => is_string($category) ? $category : '',
					'label' => $label,
					'quantity' => is_int($quantity) ? $quantity : 1,
				];
			}
		}
		return [
			'id' => $template->id,
			'name' => $template->name,
			'items' => $items,
			'createdAt' => $template->createdAt->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM),
		];
	}
}
