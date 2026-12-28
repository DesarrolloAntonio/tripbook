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
 * A lodging, transport or activity booking belonging to a trip, with optional Nextcloud Files attachments.
 *
 * @psalm-suppress MissingConstructor, PossiblyUnusedProperty hydrated by the ORM
 */
#[Entity(name: 'tripbook_trip_bookings')]
final class TripBooking {
	#[Id]
	#[Column(name: 'id', type: ColumnType::String, length: 36)]
	public string $id;

	#[Column(name: 'user_id', type: ColumnType::String, length: 64)]
	public string $userId;

	#[Column(name: 'trip_id', type: ColumnType::String, length: 36)]
	public string $tripId;

	#[Column(name: 'kind', type: ColumnType::String, length: 24)]
	public string $kind;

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

	#[Column(name: 'provider', type: ColumnType::String, length: 120, nullable: true)]
	public ?string $provider = null;

	#[Column(name: 'confirmation_code', type: ColumnType::String, length: 120, nullable: true)]
	public ?string $confirmationCode = null;

	#[Column(name: 'url', type: ColumnType::String, length: 2048, nullable: true)]
	public ?string $url = null;

	#[Column(name: 'notes', type: ColumnType::Text, nullable: true)]
	public ?string $notes = null;

	/** JSON-encoded list of Nextcloud file IDs (integers). */
	#[Column(name: 'file_ids', type: ColumnType::Text)]
	public string $fileIds = '[]';

	#[Column(name: 'position', type: ColumnType::Integer, default: 0)]
	public int $position = 0;

	#[Column(name: 'created_at', type: ColumnType::DatetimeImmutable)]
	public \DateTimeImmutable $createdAt;

	#[Column(name: 'updated_at', type: ColumnType::DatetimeImmutable)]
	public \DateTimeImmutable $updatedAt;
}
