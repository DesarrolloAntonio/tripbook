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
 * A revocable public link to a single trip, with the sections its owner chose to show.
 *
 * @psalm-suppress MissingConstructor, PossiblyUnusedProperty hydrated by the ORM
 */
#[Entity(name: 'tripbook_trip_shares')]
final class TripShare {
	#[Id]
	#[Column(name: 'trip_id', type: ColumnType::String, length: 36)]
	public string $tripId;

	#[Column(name: 'user_id', type: ColumnType::String, length: 64)]
	public string $userId;

	#[Column(name: 'token', type: ColumnType::String, length: 64)]
	public string $token;

	#[Column(name: 'show_map', type: ColumnType::Boolean, default: true)]
	public bool $showMap = true;

	#[Column(name: 'show_figures', type: ColumnType::Boolean, default: true)]
	public bool $showFigures = true;

	#[Column(name: 'show_days', type: ColumnType::Boolean, default: true)]
	public bool $showDays = true;

	#[Column(name: 'show_notes', type: ColumnType::Boolean, default: true)]
	public bool $showNotes = false;

	#[Column(name: 'show_photos', type: ColumnType::Boolean, default: true)]
	public bool $showPhotos = true;

	#[Column(name: 'created_at', type: ColumnType::DatetimeImmutable)]
	public \DateTimeImmutable $createdAt;

	#[Column(name: 'updated_at', type: ColumnType::DatetimeImmutable)]
	public \DateTimeImmutable $updatedAt;
}
