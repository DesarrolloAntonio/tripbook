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
#[Entity(name: 'tripbook_places')]
final class Place extends SyncEntity {

	#[Column(name: 'name', type: ColumnType::String, length: 255)]
	public string $name;

	#[Column(name: 'description', type: ColumnType::Text, nullable: true)]
	public ?string $description = null;

	#[Column(name: 'latitude', type: ColumnType::Float, nullable: true)]
	public ?float $latitude = null;

	#[Column(name: 'longitude', type: ColumnType::Float, nullable: true)]
	public ?float $longitude = null;

	#[Column(name: 'location_text', type: ColumnType::String, length: 255, nullable: true)]
	public ?string $locationText = null;

	/** A built-in category (PlaceValidator::CATEGORIES) or the id of one of the user's categories. */
	#[Column(name: 'category', type: ColumnType::String, length: 36)]
	public string $category;

	#[Column(name: 'status', type: ColumnType::String, length: 16)]
	public string $status;

	#[Column(name: 'rating', type: ColumnType::Smallint, nullable: true)]
	public ?int $rating = null;

	#[Column(name: 'link', type: ColumnType::String, length: 2048, nullable: true)]
	public ?string $link = null;

	#[Column(name: 'source_url', type: ColumnType::String, length: 2048, nullable: true)]
	public ?string $sourceUrl = null;

	/** @var list<string> */
	#[Column(name: 'tags', type: ColumnType::Json)]
	public array $tags = [];

	#[Column(name: 'cover_photo_id', type: ColumnType::String, length: 36, nullable: true)]
	public ?string $coverPhotoId = null;
}
