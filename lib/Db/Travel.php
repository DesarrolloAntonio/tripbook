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
 * Travel time from the user's home to a place. Primary key (place_id, user_id); both must be
 * set before insert.
 *
 * @psalm-suppress MissingConstructor, PossiblyUnusedProperty hydrated by the ORM
 */
#[Entity(name: 'tripbook_travel')]
final class Travel {
	public const string OK = 'ok';
	public const string PENDING = 'pending';
	public const string FAILED = 'failed';
	/** No road joins the home and the place (it lies overseas, say): final until one of them moves. */
	public const string NO_ROUTE = 'no_route';
	/** No travel: no home, or the place has no coordinates or was deleted. */
	public const string NONE = 'none';
	/** Statuses that the daily retry picks up. */
	public const array UNFINISHED = [self::FAILED, self::PENDING];

	#[Id]
	#[Column(name: 'place_id', type: ColumnType::String, length: 36)]
	public string $placeId;

	#[Id]
	#[Column(name: 'user_id', type: ColumnType::String, length: 64)]
	public string $userId;

	#[Column(name: 'duration_s', type: ColumnType::Integer, nullable: true)]
	public ?int $durationS = null;

	#[Column(name: 'distance_m', type: ColumnType::Integer, nullable: true)]
	public ?int $distanceM = null;

	/** ok | pending | failed | no_route | none */
	#[Column(name: 'status', type: ColumnType::String, length: 16)]
	public string $status = 'pending';

	#[Column(name: 'version', type: ColumnType::Bigint)]
	public int $version = 0;
}
