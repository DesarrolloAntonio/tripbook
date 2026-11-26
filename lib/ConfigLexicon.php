<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook;

use OCP\Config\Lexicon\Entry;
use OCP\Config\Lexicon\ILexicon;
use OCP\Config\Lexicon\Strictness;
use OCP\Config\ValueType;

/**
 * App config keys (admin settings, `occ config:app:set tripbook <key> --value=...`).
 *
 * @psalm-suppress UnusedClass registered in Application
 */
final class ConfigLexicon implements ILexicon {
	/** Routing service for travel times. */
	public const string OSRM_URL = 'osrm_url';
	public const string OSRM_URL_DEFAULT = 'https://router.project-osrm.org';
	/** Geocoding service. */
	public const string NOMINATIM_URL = 'nominatim_url';
	public const string NOMINATIM_URL_DEFAULT = 'https://nominatim.openstreetmap.org';
	/** Days a deleted row stays as a tombstone before it is purged. */
	public const string TOMBSTONE_DAYS = 'tombstone_days';
	public const int TOMBSTONE_DAYS_DEFAULT = 90;

	#[\Override]
	public function getStrictness(): Strictness {
		return Strictness::NOTICE;
	}

	#[\Override]
	public function getAppConfigs(): array {
		return [
			new Entry(self::OSRM_URL, ValueType::STRING, self::OSRM_URL_DEFAULT, 'Base URL of the OSRM routing service'),
			new Entry(self::NOMINATIM_URL, ValueType::STRING, self::NOMINATIM_URL_DEFAULT, 'Base URL of the Nominatim geocoding service'),
			new Entry(self::TOMBSTONE_DAYS, ValueType::INT, self::TOMBSTONE_DAYS_DEFAULT, 'Days a deleted row is kept so that clients learn about the deletion'),
		];
	}

	#[\Override]
	public function getUserConfigs(): array {
		return [];
	}
}
