<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Http;

use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Service\ServiceUrl;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCP\IAppConfig;

/**
 * Free-text place search through a Nominatim server (admin configurable). The public server of
 * OpenStreetMap is asked at its pace: its usage policy allows one request a second.
 */
class NominatimClient {
	public const int LIMIT = 5;

	private const string PUBLIC_HOST = 'nominatim.openstreetmap.org';
	/** The most detail the service gives: buildings and what stands on its own. */
	private const int REVERSE_ZOOM = 18;
	/** What a traveller would say they stopped at; anything else is named after its locality. */
	private const array NAMED_CATEGORIES = ['tourism', 'historic', 'natural', 'leisure', 'place', 'waterway'];
	/** Address keys that name a specific sight or landmark at the point. */
	private const array POI_ADDRESS_KEYS = ['tourism', 'historic', 'leisure', 'natural', 'square'];
	/** Urban area keys used to disambiguate multiple stops inside the same city. */
	private const array AREA_KEYS = ['neighbourhood', 'quarter', 'suburb', 'city_district'];
	/** Keys of an address that name the locality, the smallest first. */
	private const array LOCALITY_KEYS = ['hamlet', 'village', 'town', 'city', 'suburb', 'municipality', 'county'];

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
		$body = $this->ask('/search?' . http_build_query(['q' => $query, 'format' => 'jsonv2', 'limit' => self::LIMIT]), $language);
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
	 * The name of what is at a point: a sight or a natural feature by its own name, anything
	 * else by the village, town or city it is in.
	 *
	 * @param string|null $language sent as Accept-Language so names come in the user's language
	 * @return ?string '' when nothing there has a name; null when the service fails
	 */
	public function nameAt(float $latitude, float $longitude, ?string $language = null): ?string {
		$body = $this->ask('/reverse?' . http_build_query(['lat' => $latitude, 'lon' => $longitude, 'format' => 'jsonv2', 'zoom' => self::REVERSE_ZOOM, 'addressdetails' => 1]), $language);
		if ($body === null) {
			return null;
		}
		$ownName = self::text($body['name'] ?? null);
		if ($ownName !== '' && in_array($body['category'] ?? null, self::NAMED_CATEGORIES, true)) {
			return $ownName;
		}
		/** @var mixed $address */
		$address = $body['address'] ?? null;
		if (!is_array($address)) {
			return '';
		}
		foreach (self::POI_ADDRESS_KEYS as $key) {
			$poi = self::text($address[$key] ?? null);
			if ($poi !== '') {
				return $poi;
			}
		}
		foreach (self::LOCALITY_KEYS as $key) {
			$locality = self::text($address[$key] ?? null);
			if ($locality === '') {
				continue;
			}
			if ($key === 'city') {
				foreach (self::AREA_KEYS as $areaKey) {
					$area = self::text($address[$areaKey] ?? null);
					if ($area !== '' && mb_strtolower($area) !== mb_strtolower($locality)) {
						return $area . ', ' . $locality;
					}
				}
			}
			return $locality;
		}
		return '';
	}

	private static function text(mixed $value): string {
		return is_string($value) ? trim($value) : '';
	}

	/**
	 * @return array<array-key, mixed>|null the answer; null when the service fails or, at the
	 *                                      public one, the turn of this instance does not come
	 */
	private function ask(string $pathAndQuery, ?string $language): ?array {
		if ($this->usesPublicService() && !$this->pace->takeTurn('nominatim')) {
			return null;
		}
		return $this->fetcher->getFromConfiguredService($this->baseUrl() . $pathAndQuery, $language === null || $language === '' ? [] : ['Accept-Language' => $language]);
	}

	private function baseUrl(): string {
		return rtrim(ServiceUrl::of($this->config, ConfigLexicon::NOMINATIM_URL, ConfigLexicon::NOMINATIM_URL_DEFAULT), '/');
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
