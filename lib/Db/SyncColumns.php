<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCP\AppFramework\ORM\Attribute\Column;
use OCP\AppFramework\ORM\Attribute\Id;
use OCP\DB\Schema\ColumnType;

/**
 * Columns shared by every syncable row (places, collections, memberships, photos, categories).
 */
trait SyncColumns {
	/** Client-provided UUID v7 (lowercase). Must be set before insert. */
	#[Id]
	#[Column(name: 'id', type: ColumnType::String, length: 36)]
	public string $id;

	#[Column(name: 'user_id', type: ColumnType::String, length: 64)]
	public string $userId;

	#[Column(name: 'version', type: ColumnType::Bigint)]
	public int $version = 0;

	/** @var array<string, int> */
	#[Column(name: 'field_versions', type: ColumnType::Json)]
	public array $fieldVersions = [];

	#[Column(name: 'deleted', type: ColumnType::Boolean)]
	public bool $deleted = false;

	#[Column(name: 'created_at', type: ColumnType::DatetimeImmutable)]
	public \DateTimeImmutable $createdAt;

	#[Column(name: 'updated_at', type: ColumnType::DatetimeImmutable)]
	public \DateTimeImmutable $updatedAt;
}
