<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Http;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ConfigLexicon;
use OCP\IAppConfig;

/**
 * Free-text place search through a Nominatim server (admin configurable).
 */
class NominatimClient {
	public const int LIMIT = 5;
	private const float MAX_LATITUDE = 90.0;
	private const float MAX_LONGITUDE = 180.0;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly JsonFetcher $fetcher,
		private readonly IAppConfig $config,
	) {
	}

	/**
	 * @param string|null $language sent as Accept-Language so labels come in the user's language
	 * @return list<array{lat: float, lon: float, label: string}>|null null when the service fails
	 */
	public function search(string $query, ?string $language = null): ?array {
		$base = rtrim($this->config->getValueString(Application::APP_ID, ConfigLexicon::NOMINATIM_URL, ConfigLexicon::NOMINATIM_URL_DEFAULT), '/');
		$url = $base . '/search?' . http_build_query(['q' => $query, 'format' => 'jsonv2', 'limit' => self::LIMIT]);

		$body = $this->fetcher->getFromConfiguredService($url, $language === null || $language === '' ? [] : ['Accept-Language' => $language]);
		if ($body === null || !array_is_list($body)) {
			return null;
		}
		$results = [];
		/** @var mixed $item */
		foreach ($body as $item) {
			if (!is_array($item)) {
				continue;
			}
			$hit = self::hit($item);
			if ($hit !== null) {
				$results[] = $hit;
			}
		}
		return $results;
	}

	/**
	 * @param array<array-key, mixed> $item
	 * @return array{lat: float, lon: float, label: string}|null null when the hit has no label or no valid position
	 */
	private static function hit(array $item): ?array {
		/** @var mixed $label */
		$label = $item['display_name'] ?? null;
		if (!is_string($label) || trim($label) === '' || !is_numeric($item['lat'] ?? null) || !is_numeric($item['lon'] ?? null)) {
			return null;
		}
		$lat = (float)$item['lat'];
		$lon = (float)$item['lon'];
		if (abs($lat) > self::MAX_LATITUDE || abs($lon) > self::MAX_LONGITUDE) {
			return null;
		}
		return ['lat' => $lat, 'lon' => $lon, 'label' => $label];
	}
}
