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
#[Entity(name: 'tripbook_photos')]
final class Photo extends SyncEntity {

	#[Column(name: 'place_id', type: ColumnType::String, length: 36)]
	public string $placeId;

	#[Column(name: 'position', type: ColumnType::Integer)]
	public int $position;

	#[Column(name: 'caption', type: ColumnType::String, length: 512, nullable: true)]
	public ?string $caption = null;

	#[Column(name: 'attribution', type: ColumnType::String, length: 512, nullable: true)]
	public ?string $attribution = null;

	#[Column(name: 'source_url', type: ColumnType::String, length: 2048, nullable: true)]
	public ?string $sourceUrl = null;

	#[Column(name: 'file_id', type: ColumnType::Bigint, nullable: true)]
	public ?int $fileId = null;

	#[Column(name: 'mime', type: ColumnType::String, length: 64, nullable: true)]
	public ?string $mime = null;
}
