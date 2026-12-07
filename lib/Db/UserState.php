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
#[Entity(name: 'tripbook_users')]
final class UserState {
	public const int MATCH_RADIUS_DEFAULT = 300;

	#[Id]
	#[Column(name: 'user_id', type: ColumnType::String, length: 64)]
	public string $userId;

	/** Last version handed out to this user (see VersionClock). */
	#[Column(name: 'version', type: ColumnType::Bigint)]
	public int $version = 0;

	/** Highest version whose tombstones have been purged. */
	#[Column(name: 'purged_version', type: ColumnType::Bigint)]
	public int $purgedVersion = 0;

	#[Column(name: 'home_lat', type: ColumnType::Float, nullable: true)]
	public ?float $homeLat = null;

	#[Column(name: 'home_lon', type: ColumnType::Float, nullable: true)]
	public ?float $homeLon = null;

	/**
	 * @psalm-assert-if-true float $this->homeLat
	 * @psalm-assert-if-true float $this->homeLon
	 */
	public function hasHome(): bool {
		return $this->homeLat !== null && $this->homeLon !== null;
	}

	#[Column(name: 'home_label', type: ColumnType::String, length: 255, nullable: true)]
	public ?string $homeLabel = null;

	#[Column(name: 'photo_folder', type: ColumnType::String, length: 255, default: 'Tripbook')]
	public string $photoFolder = 'Tripbook';

	/** How far from a stop of a trip a place may be to be suggested as the place of the stop, in metres. */
	#[Column(name: 'match_radius_m', type: ColumnType::Integer, default: self::MATCH_RADIUS_DEFAULT)]
	public int $matchRadiusM = self::MATCH_RADIUS_DEFAULT;

	#[Column(name: 'settings_version', type: ColumnType::Bigint)]
	public int $settingsVersion = 0;
}
