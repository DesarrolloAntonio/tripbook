<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook;

use OCP\Config\Lexicon\Entry;
use OCP\Config\Lexicon\ILexicon;
use OCP\Config\Lexicon\Strictness;
use OCP\Config\ValueType;
use OCP\IAppConfig;

/**
 * App config keys (admin settings, `occ config:app:set tripbook <key> --value=...`).
 *
 * @psalm-suppress UnusedClass registered in Application
 */
final class ConfigLexicon implements ILexicon {
	/** Routing service for travel times. */
	public const string OSRM_URL = 'osrm_url';
	public const string OSRM_URL_DEFAULT = 'https://router.project-osrm.org';
	/** Routing service for walking routes between nearby trip stops. */
	public const string OSRM_FOOT_URL = 'osrm_foot_url';
	public const string OSRM_FOOT_URL_DEFAULT = 'https://routing.openstreetmap.de/routed-foot';
	/** Geocoding service. */
	public const string NOMINATIM_URL = 'nominatim_url';
	public const string NOMINATIM_URL_DEFAULT = 'https://nominatim.openstreetmap.org';
	/** Style document of the web map (MapLibre style JSON). */
	public const string MAP_STYLE_URL = 'map_style_url';
	public const string MAP_STYLE_URL_DEFAULT = 'https://tiles.openfreemap.org/styles/liberty';
	/** Space-separated hosts the map may load tiles, sprites and fonts from, besides the style's own host. */
	public const string MAP_EXTRA_DOMAINS = 'map_extra_domains';
	/** Fill in a new place from its name (Wikipedia, geocoding). */
	public const string AUTOFILL_ENABLED = 'autofill_enabled';
	/** Let the autofill draft descriptions with the instance's text generation (when available). */
	public const string AUTOFILL_AI_ENABLED = 'autofill_ai_enabled';
	/** Wikipedia language tried when the user's language has no article. */
	public const string WIKIPEDIA_FALLBACK_LANG = 'wikipedia_fallback_lang';
	public const string WIKIPEDIA_FALLBACK_LANG_DEFAULT = 'en';
	/** Days a deleted row stays as a tombstone before it is purged. */
	public const string TOMBSTONE_DAYS = 'tombstone_days';
	public const int TOMBSTONE_DAYS_DEFAULT = 90;
	/** Base URL of an Immich server reachable from Nextcloud (admin-configured, may be on LAN). */
	public const string IMMICH_URL = 'immich_url';
	/** Optional browser-reachable Immich URL for "Open in Immich" links in the lightbox. */
	public const string IMMICH_PUBLIC_URL = 'immich_public_url';
	/** Per-user encrypted Immich API key. */
	public const string IMMICH_API_KEY = 'immich_api_key';

	#[\Override]
	public function getStrictness(): Strictness {
		return Strictness::NOTICE;
	}

	#[\Override]
	public function getAppConfigs(): array {
		return [
			new Entry(self::OSRM_URL, ValueType::STRING, self::OSRM_URL_DEFAULT, 'Base URL of the OSRM routing service'),
			new Entry(self::OSRM_FOOT_URL, ValueType::STRING, self::OSRM_FOOT_URL_DEFAULT, 'Base URL of the OSRM walking routing service'),
			new Entry(self::NOMINATIM_URL, ValueType::STRING, self::NOMINATIM_URL_DEFAULT, 'Base URL of the Nominatim geocoding service'),
			new Entry(self::MAP_STYLE_URL, ValueType::STRING, self::MAP_STYLE_URL_DEFAULT, 'URL of the map style used by the web interface'),
			new Entry(self::MAP_EXTRA_DOMAINS, ValueType::STRING, '', 'Extra hosts (space-separated) the map may load tiles, sprites and fonts from'),
			new Entry(self::AUTOFILL_ENABLED, ValueType::BOOL, true, 'Whether the web interface can fill in a new place from its name'),
			new Entry(self::AUTOFILL_AI_ENABLED, ValueType::BOOL, true, 'Whether the autofill may draft a description with the instance text generation'),
			new Entry(self::WIKIPEDIA_FALLBACK_LANG, ValueType::STRING, self::WIKIPEDIA_FALLBACK_LANG_DEFAULT, 'Wikipedia language used when the user language has no article'),
			new Entry(self::TOMBSTONE_DAYS, ValueType::INT, self::TOMBSTONE_DAYS_DEFAULT, 'Days a deleted row is kept so that clients learn about the deletion'),
			new Entry(self::IMMICH_URL, ValueType::STRING, '', 'Base URL of the Immich server used to import trip albums and proxy photo previews'),
			new Entry(self::IMMICH_PUBLIC_URL, ValueType::STRING, '', 'Optional browser-reachable Immich URL used for Open in Immich links'),
		];
	}

	#[\Override]
	public function getUserConfigs(): array {
		return [
			new Entry(self::IMMICH_API_KEY, ValueType::STRING, '', 'Encrypted personal Immich API key of the user', flags: IAppConfig::FLAG_SENSITIVE),
		];
	}
}
