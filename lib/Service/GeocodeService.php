<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\Http\NominatimClient;
use OCP\ICache;
use OCP\ICacheFactory;

/**
 * Geocoding with a shared cache: the same search (ignoring case and spacing) is asked of the
 * external service once every 30 days. Failures are not cached.
 */
final class GeocodeService {
	public const int TTL_SECONDS = 30 * 24 * 3600;
	/** Decimals of a degree that tell positions apart when naming them: about ten metres. */
	private const int NAME_DECIMALS = 4;

	private readonly ICache $cache;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly NominatimClient $nominatim,
		ICacheFactory $cacheFactory,
	) {
		$this->cache = $cacheFactory->createDistributed('tripbook_geocode');
	}

	/**
	 * @return list<array{lat: float, lon: float, label: string}>
	 * @throws UpstreamFailed
	 */
	public function search(string $query, ?string $language = null): array {
		$normalized = SearchText::normalize($query);
		$key = hash('sha256', ($language ?? '') . "\n" . $normalized);

		/** @var mixed $cached */
		$cached = $this->cache->get($key);
		if (is_string($cached)) {
			/** @var list<array{lat: float, lon: float, label: string}>|null $decoded */
			$decoded = json_decode($cached, true);
			if (is_array($decoded)) {
				return self::deduplicate($decoded);
			}
		}

		$results = $this->nominatim->search($normalized, $language);
		if ($results === null) {
			throw new UpstreamFailed('The geocoding service is not available');
		}
		$results = self::deduplicate($results);
		$this->cache->set($key, json_encode($results, JSON_THROW_ON_ERROR), self::TTL_SECONDS);
		return $results;
	}

	/**
	 * Drops duplicate results sharing the same normalized label (Nominatim often returns
	 * multiple boundaries/nodes with an identical display_name).
	 *
	 * @param list<array{lat: float, lon: float, label: string}> $results
	 * @return list<array{lat: float, lon: float, label: string}>
	 */
	private static function deduplicate(array $results): array {
		$seen = [];
		$unique = [];
		foreach ($results as $item) {
			$key = SearchText::normalize($item['label']);
			if (isset($seen[$key])) {
				continue;
			}
			$seen[$key] = true;
			$unique[] = $item;
		}
		return $unique;
	}

	/**
	 * The name of what is at a point (see NominatimClient::nameAt), asked once for every
	 * position of about ten metres around.
	 *
	 * @return string '' when nothing there has a name
	 * @throws UpstreamFailed
	 */
	public function nameAt(float $latitude, float $longitude, ?string $language = null): string {
		$latitude = round($latitude, self::NAME_DECIMALS);
		$longitude = round($longitude, self::NAME_DECIMALS);
		$key = hash('sha256', 'name' . "\n" . ($language ?? '') . "\n" . $latitude . ',' . $longitude);
		/** @var mixed $cached */
		$cached = $this->cache->get($key);
		if (is_string($cached)) {
			return $cached;
		}
		$name = $this->nominatim->nameAt($latitude, $longitude, $language);
		if ($name === null) {
			throw new UpstreamFailed('The geocoding service is not available');
		}
		$this->cache->set($key, $name, self::TTL_SECONDS);
		return $name;
	}
}
