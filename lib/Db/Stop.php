<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\ORM\Attribute\Column;
use OCP\AppFramework\ORM\Attribute\Entity;
use OCP\DB\Schema\ColumnType;

/**
 * A place where the traveller stopped during a trip: some of the trip's photos. Where it is
 * and when it was are read from those photos, never stored.
 *
 * @psalm-suppress MissingConstructor, PossiblyUnusedProperty hydrated by the ORM
 */
#[Entity(name: 'tripbook_stops')]
final class Stop extends SyncEntity {
	#[Column(name: 'trip_id', type: ColumnType::String, length: 36)]
	public string $tripId;

	/** Null until the server or the user names it. */
	#[Column(name: 'name', type: ColumnType::String, length: 255, nullable: true)]
	public ?string $name = null;
}
