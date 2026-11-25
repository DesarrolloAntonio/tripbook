<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Db;

use OCP\AppFramework\ORM\Attribute\Column;
use OCP\AppFramework\ORM\Attribute\Entity;
use OCP\DB\Schema\ColumnType;

/**
 * @psalm-suppress MissingConstructor, PossiblyUnusedProperty hydrated by the ORM
 */
#[Entity(name: 'viajes_collections')]
final class Collection {
	use SyncColumns;

	#[Column(name: 'name', type: ColumnType::String, length: 255)]
	public string $name;

	#[Column(name: 'description', type: ColumnType::Text, nullable: true)]
	public ?string $description = null;
}
