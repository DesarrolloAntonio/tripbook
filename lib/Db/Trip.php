<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\ORM\Attribute\Column;
use OCP\AppFramework\ORM\Attribute\Entity;
use OCP\DB\Schema\ColumnType;

/**
 * A trip: a name, the dates the user set (the shown range falls back to its photos), notes and
 * the photos that tell it (TripPhoto).
 *
 * @psalm-suppress MissingConstructor, PossiblyUnusedProperty hydrated by the ORM
 */
#[Entity(name: 'tripbook_trips')]
final class Trip extends SyncEntity {
	#[Column(name: 'name', type: ColumnType::String, length: 255)]
	public string $name;

	/** Y-m-d, set by the user; null to use the dates of the photos. */
	#[Column(name: 'start_date', type: ColumnType::String, length: 10, nullable: true)]
	public ?string $startDate = null;

	/** Y-m-d, set by the user; null to use the dates of the photos. */
	#[Column(name: 'end_date', type: ColumnType::String, length: 10, nullable: true)]
	public ?string $endDate = null;

	#[Column(name: 'notes', type: ColumnType::Text, nullable: true)]
	public ?string $notes = null;

	/**
	 * Markdown notes per day, keyed by YYYY-MM-DD.
	 *
	 * @var array<string, string>|null
	 */
	#[Column(name: 'day_notes', type: ColumnType::Json, nullable: true)]
	public ?array $dayNotes = null;

	#[Column(name: 'cover_photo_id', type: ColumnType::String, length: 36, nullable: true)]
	public ?string $coverPhotoId = null;

	/**
	 * Where the photos came from, set by the server on the first import.
	 *
	 * @var array{kind: string, ref: string}|null
	 */
	#[Column(name: 'source', type: ColumnType::Json, nullable: true)]
	public ?array $source = null;

	/** Optional target budget for the trip (2-decimal positive amount). */
	#[Column(name: 'budget_amount', type: ColumnType::Float, nullable: true)]
	public ?float $budgetAmount = null;

	/** ISO 4217 3-letter uppercase currency code for the trip budget (e.g. EUR, USD). */
	#[Column(name: 'budget_currency', type: ColumnType::String, length: 3, nullable: true)]
	public ?string $budgetCurrency = null;
}
