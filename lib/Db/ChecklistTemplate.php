<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\ORM\Attribute\Column;
use OCP\AppFramework\ORM\Attribute\Entity;
use OCP\AppFramework\ORM\Attribute\Id;
use OCP\DB\Schema\ColumnType;

/**
 * A reusable packing list / checklist template saved by a user.
 *
 * @psalm-suppress MissingConstructor, PossiblyUnusedProperty hydrated by the ORM
 */
#[Entity(name: 'tripbook_checklist_templates')]
final class ChecklistTemplate {
	#[Id]
	#[Column(name: 'id', type: ColumnType::String, length: 36)]
	public string $id;

	#[Column(name: 'user_id', type: ColumnType::String, length: 64)]
	public string $userId;

	#[Column(name: 'name', type: ColumnType::String, length: 120)]
	public string $name;

	/** JSON-encoded list of `{category: string, label: string, quantity: int}`. */
	#[Column(name: 'items', type: ColumnType::Text)]
	public string $items;

	#[Column(name: 'created_at', type: ColumnType::DatetimeImmutable)]
	public \DateTimeImmutable $createdAt;
}
