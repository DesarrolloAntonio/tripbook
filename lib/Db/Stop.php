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
	public const string MATCH_CONFIRMED = 'confirmed';
	public const string MATCH_REJECTED = 'rejected';
	public const array MATCHES = [self::MATCH_CONFIRMED, self::MATCH_REJECTED];

	#[Column(name: 'trip_id', type: ColumnType::String, length: 36)]
	public string $tripId;

	/** Null until the server or the user names it. */
	#[Column(name: 'name', type: ColumnType::String, length: 255, nullable: true)]
	public ?string $name = null;

	/** The place of the user that the stop was at, or that the user said it was not: see `match`. */
	#[Column(name: 'place_id', type: ColumnType::String, length: 36, nullable: true)]
	public ?string $placeId = null;

	/** What the user decided about `placeId` (self::MATCHES); null, as the place, while nothing is decided. */
	#[Column(name: 'place_match', type: ColumnType::String, length: 16, nullable: true)]
	public ?string $match = null;

	/** Markdown note written by the user for this stop. */
	#[Column(name: 'note', type: ColumnType::Text, nullable: true)]
	public ?string $note = null;

	/** Calendar date Y-m-d for a stop built without photos; null when photos decide its day. */
	#[Column(name: 'stop_date', type: ColumnType::String, length: 10, nullable: true)]
	public ?string $date = null;

	/** Optional coordinates for a stop placed without photos (search or map pin). */
	#[Column(name: 'latitude', type: ColumnType::Float, nullable: true)]
	public ?float $latitude = null;

	#[Column(name: 'longitude', type: ColumnType::Float, nullable: true)]
	public ?float $longitude = null;

	/** Optional manual order among stops of the same day (0, 1, 2…); null to sort by photo time. */
	#[Column(name: 'position', type: ColumnType::Integer, nullable: true)]
	public ?int $position = null;
}
