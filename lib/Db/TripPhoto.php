<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\ORM\Attribute\Column;
use OCP\AppFramework\ORM\Attribute\Entity;
use OCP\DB\Schema\ColumnType;

/**
 * A photo of a trip: either a reference to an image in the user's Files (`fileId`, never copied,
 * moved or deleted by the app) or a reference to an external server such as Immich
 * (`externalSource` + `externalId`, `fileId = null`), with the moment and position it was taken.
 *
 * @psalm-suppress MissingConstructor, PossiblyUnusedProperty hydrated by the ORM
 */
#[Entity(name: 'tripbook_trip_photos')]
final class TripPhoto extends SyncEntity {
	public const string EXTERNAL_IMMICH = 'immich';

	#[Column(name: 'trip_id', type: ColumnType::String, length: 36)]
	public string $tripId;

	#[Column(name: 'file_id', type: ColumnType::Bigint, nullable: true)]
	public ?int $fileId = null;

	/** External photo source (e.g. `immich`), or null for a photo stored in Nextcloud Files. */
	#[Column(name: 'external_source', type: ColumnType::String, length: 32, nullable: true)]
	public ?string $externalSource = null;

	/** Asset identifier on the external source; null for a photo stored in Nextcloud Files. */
	#[Column(name: 'external_id', type: ColumnType::String, length: 128, nullable: true)]
	public ?string $externalId = null;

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

	/** Server-internal album key (`album:<name>` or `immich:<id>`) where this photo was confirmed present. */
	#[Column(name: 'synced_album_key', type: ColumnType::String, length: 300, nullable: true)]
	public ?string $syncedAlbumKey = null;
}
