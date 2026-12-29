<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\ORM\Attribute\Column;
use OCP\AppFramework\ORM\Attribute\Entity;
use OCP\DB\Schema\ColumnType;

/**
 * One expense recorded on a trip, with optional link to a booking and zero-copy Nextcloud Files
 * receipt attachments (syncable).
 *
 * @psalm-suppress MissingConstructor, PossiblyUnusedProperty hydrated by the ORM
 */
#[Entity(name: 'tripbook_trip_expenses')]
final class TripExpense extends SyncEntity {
	#[Column(name: 'trip_id', type: ColumnType::String, length: 36)]
	public string $tripId;

	#[Column(name: 'category', type: ColumnType::String, length: 24)]
	public string $category = 'other';

	#[Column(name: 'title', type: ColumnType::String, length: 200)]
	public string $title;

	#[Column(name: 'amount', type: ColumnType::Float)]
	public float $amount;

	#[Column(name: 'currency', type: ColumnType::String, length: 3)]
	public string $currency;

	#[Column(name: 'expense_date', type: ColumnType::String, length: 10, nullable: true)]
	public ?string $date = null;

	#[Column(name: 'notes', type: ColumnType::Text, nullable: true)]
	public ?string $notes = null;

	#[Column(name: 'booking_id', type: ColumnType::String, length: 36, nullable: true)]
	public ?string $bookingId = null;

	/**
	 * Ordered list of unique positive Nextcloud file IDs (receipts / invoices).
	 *
	 * @var list<int>
	 */
	#[Column(name: 'file_ids', type: ColumnType::Json)]
	public array $fileIds = [];

	#[Column(name: 'position', type: ColumnType::Integer, default: 0)]
	public int $position = 0;
}
