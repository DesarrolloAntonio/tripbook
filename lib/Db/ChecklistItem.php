<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\ORM\Attribute\Column;
use OCP\AppFramework\ORM\Attribute\Entity;
use OCP\DB\Schema\ColumnType;

/**
 * One item on a trip's packing list or preparation checklist (syncable).
 *
 * @psalm-suppress MissingConstructor, PossiblyUnusedProperty hydrated by the ORM
 */
#[Entity(name: 'tripbook_trip_checklists')]
final class ChecklistItem extends SyncEntity {
	#[Column(name: 'trip_id', type: ColumnType::String, length: 36)]
	public string $tripId;

	#[Column(name: 'category', type: ColumnType::String, length: 64, default: '')]
	public string $category = '';

	#[Column(name: 'label', type: ColumnType::String, length: 255)]
	public string $label;

	#[Column(name: 'quantity', type: ColumnType::Integer, default: 1)]
	public int $quantity = 1;

	#[Column(name: 'checked', type: ColumnType::Boolean, default: false)]
	public bool $checked = false;

	#[Column(name: 'position', type: ColumnType::Integer, default: 0)]
	public int $position = 0;
}
