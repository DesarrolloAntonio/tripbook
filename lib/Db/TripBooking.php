<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\ORM\Attribute\Column;
use OCP\AppFramework\ORM\Attribute\Entity;
use OCP\DB\Schema\ColumnType;

/**
 * A lodging, transport or activity booking belonging to a trip, with optional Nextcloud Files
 * attachments (syncable).
 *
 * @psalm-suppress MissingConstructor, PossiblyUnusedProperty hydrated by the ORM
 */
#[Entity(name: 'tripbook_trip_bookings')]
final class TripBooking extends SyncEntity {
	#[Column(name: 'trip_id', type: ColumnType::String, length: 36)]
	public string $tripId;

	#[Column(name: 'kind', type: ColumnType::String, length: 24)]
	public string $kind = 'other';

	#[Column(name: 'title', type: ColumnType::String, length: 200)]
	public string $title;

	#[Column(name: 'start_date', type: ColumnType::String, length: 10, nullable: true)]
	public ?string $startDate = null;

	#[Column(name: 'start_time', type: ColumnType::String, length: 5, nullable: true)]
	public ?string $startTime = null;

	#[Column(name: 'end_date', type: ColumnType::String, length: 10, nullable: true)]
	public ?string $endDate = null;

	#[Column(name: 'end_time', type: ColumnType::String, length: 5, nullable: true)]
	public ?string $endTime = null;

	#[Column(name: 'location', type: ColumnType::String, length: 255, nullable: true)]
	public ?string $location = null;

	#[Column(name: 'end_location', type: ColumnType::String, length: 255, nullable: true)]
	public ?string $endLocation = null;

	#[Column(name: 'provider', type: ColumnType::String, length: 120, nullable: true)]
	public ?string $provider = null;

	#[Column(name: 'confirmation_code', type: ColumnType::String, length: 120, nullable: true)]
	public ?string $confirmationCode = null;

	#[Column(name: 'url', type: ColumnType::String, length: 2048, nullable: true)]
	public ?string $url = null;

	#[Column(name: 'notes', type: ColumnType::Text, nullable: true)]
	public ?string $notes = null;

	/**
	 * Ordered list of unique positive Nextcloud file IDs.
	 *
	 * @var list<int>
	 */
	#[Column(name: 'file_ids', type: ColumnType::Json)]
	public array $fileIds = [];

	#[Column(name: 'position', type: ColumnType::Integer, default: 0)]
	public int $position = 0;
}
