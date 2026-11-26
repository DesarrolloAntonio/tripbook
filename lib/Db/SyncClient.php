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
 * @psalm-suppress MissingConstructor, PossiblyUnusedProperty hydrated by the ORM
 */
#[Entity(name: 'tripbook_clients')]
final class SyncClient {
	#[Id]
	#[Column(name: 'client_id', type: ColumnType::String, length: 36)]
	public string $clientId;

	#[Column(name: 'user_id', type: ColumnType::String, length: 64)]
	public string $userId;

	#[Column(name: 'last_mutation_id', type: ColumnType::Bigint)]
	public int $lastMutationId = 0;

	#[Column(name: 'last_seen', type: ColumnType::DatetimeImmutable)]
	public \DateTimeImmutable $lastSeen;
}
