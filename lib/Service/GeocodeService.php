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
		$normalized = trim((string)preg_replace('/\s+/u', ' ', mb_strtolower(trim($query))));
		$key = hash('sha256', ($language ?? '') . "\n" . $normalized);

		/** @var mixed $cached */
		$cached = $this->cache->get($key);
		if (is_string($cached)) {
			/** @var list<array{lat: float, lon: float, label: string}>|null $decoded */
			$decoded = json_decode($cached, true);
			if (is_array($decoded)) {
				return $decoded;
			}
		}

		$results = $this->nominatim->search($normalized, $language);
		if ($results === null) {
			throw new UpstreamFailed('The geocoding service is not available');
		}
		$this->cache->set($key, json_encode($results, JSON_THROW_ON_ERROR), self::TTL_SECONDS);
		return $results;
	}
}
