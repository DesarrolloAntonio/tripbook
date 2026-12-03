<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\ORM\Attribute\Column;
use OCP\AppFramework\ORM\Attribute\Entity;
use OCP\DB\Schema\ColumnType;

/**
 * @psalm-suppress MissingConstructor, PossiblyUnusedProperty hydrated by the ORM
 */
#[Entity(name: 'tripbook_memberships')]
final class Membership extends SyncEntity {

	#[Column(name: 'place_id', type: ColumnType::String, length: 36)]
	public string $placeId;

	#[Column(name: 'collection_id', type: ColumnType::String, length: 36)]
	public string $collectionId;
}
