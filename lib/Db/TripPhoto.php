<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\ORM\Attribute\Column;
use OCP\AppFramework\ORM\Attribute\Entity;
use OCP\DB\Schema\ColumnType;

/**
 * A photo of a trip: a reference to an image in the user's Files (never copied, moved or
 * deleted by the app) with the moment and the position it was taken, read by the server.
 *
 * @psalm-suppress MissingConstructor, PossiblyUnusedProperty hydrated by the ORM
 */
#[Entity(name: 'tripbook_trip_photos')]
final class TripPhoto extends SyncEntity {
	#[Column(name: 'trip_id', type: ColumnType::String, length: 36)]
	public string $tripId;

	#[Column(name: 'file_id', type: ColumnType::Bigint)]
	public int $fileId;

	/** Local time of the camera, Y-m-d\TH:i:s (photos carry no time zone). */
	#[Column(name: 'taken_at', type: ColumnType::String, length: 19, nullable: true)]
	public ?string $takenAt = null;

	#[Column(name: 'latitude', type: ColumnType::Float, nullable: true)]
	public ?float $latitude = null;

	#[Column(name: 'longitude', type: ColumnType::Float, nullable: true)]
	public ?float $longitude = null;

	/** The stop of the trip the photo was taken at; null when it belongs to none. */
	#[Column(name: 'stop_id', type: ColumnType::String, length: 36, nullable: true)]
	public ?string $stopId = null;

	/** Left out of the trip by the user; the file is untouched. */
	#[Column(name: 'hidden', type: ColumnType::Boolean)]
	public bool $hidden = false;
}
