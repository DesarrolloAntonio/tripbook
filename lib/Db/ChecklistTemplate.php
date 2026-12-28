<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\ORM\Attribute\Column;
use OCP\AppFramework\ORM\Attribute\Entity;
use OCP\DB\Schema\ColumnType;

/**
 * A reusable packing list / checklist template saved by a user (syncable).
 *
 * @psalm-suppress MissingConstructor, PossiblyUnusedProperty hydrated by the ORM
 */
#[Entity(name: 'tripbook_checklist_templates')]
final class ChecklistTemplate extends SyncEntity {
	#[Column(name: 'name', type: ColumnType::String, length: 120)]
	public string $name;

	/**
	 * Ordered list of template items.
	 *
	 * @var list<array{category: string, label: string, quantity: int}>
	 */
	#[Column(name: 'items', type: ColumnType::Json)]
	public array $items = [];
}
