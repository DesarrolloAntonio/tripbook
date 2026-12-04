<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Http;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCP\IAppConfig;

/**
 * Free-text place search through a Nominatim server (admin configurable). The public server of
 * OpenStreetMap is asked at its pace: its usage policy allows one request a second.
 */
class NominatimClient {
	public const int LIMIT = 5;

	private const string PUBLIC_HOST = 'nominatim.openstreetmap.org';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly JsonFetcher $fetcher,
		private readonly IAppConfig $config,
		private readonly RequestPace $pace,
	) {
	}

	/** Whether searches go to the public server of OpenStreetMap, not to one of the admin's own. */
	public function usesPublicService(): bool {
		return strtolower((string)parse_url($this->baseUrl(), PHP_URL_HOST)) === self::PUBLIC_HOST;
	}

	/**
	 * @param string|null $language sent as Accept-Language so labels come in the user's language
	 * @return list<array{lat: float, lon: float, label: string}>|null null when the service fails
	 */
	public function search(string $query, ?string $language = null): ?array {
		if ($this->usesPublicService() && !$this->pace->takeTurn('nominatim')) {
			return null;
		}
		$url = $this->baseUrl() . '/search?' . http_build_query(['q' => $query, 'format' => 'jsonv2', 'limit' => self::LIMIT]);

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

	private function baseUrl(): string {
		return rtrim($this->config->getValueString(Application::APP_ID, ConfigLexicon::NOMINATIM_URL, ConfigLexicon::NOMINATIM_URL_DEFAULT), '/');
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
		if (abs($lat) > PlaceValidator::MAX_LATITUDE || abs($lon) > PlaceValidator::MAX_LONGITUDE) {
			return null;
		}
		return ['lat' => $lat, 'lon' => $lon, 'label' => $label];
	}
}
