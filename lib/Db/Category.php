<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\ORM\Attribute\Column;
use OCP\AppFramework\ORM\Attribute\Entity;
use OCP\DB\Schema\ColumnType;

/**
 * A category of the user's own, next to the built-in ones. Places refer to it by id.
 *
 * @psalm-suppress MissingConstructor, PossiblyUnusedProperty hydrated by the ORM
 */
#[Entity(name: 'tripbook_categories')]
final class Category extends SyncEntity {

	#[Column(name: 'name', type: ColumnType::String, length: 64)]
	public string $name;

	/** A key of CategoryStyles::icons(). */
	#[Column(name: 'icon', type: ColumnType::String, length: 64)]
	public string $icon;

	/** A key of CategoryStyles::colors(). */
	#[Column(name: 'color', type: ColumnType::String, length: 32)]
	public string $color;
}
