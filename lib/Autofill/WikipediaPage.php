<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Autofill;

/**
 * The page summary Wikipedia returns for an article.
 */
final readonly class WikipediaPage {
	private const float EARTH_RADIUS_KM = 6371.0;

	public function __construct(
		public string $title,
		public string $summary,
		public string $url,
		public ?string $wikidataId,
		public ?float $lat,
		public ?float $lon,
	) {
	}

	/**
	 * @param array<array-key, mixed> $summary the decoded /page/summary response
	 */
	public static function fromSummary(array $summary): ?self {
		$title = JsonNode::string($summary, 'title');
		$extract = JsonNode::string($summary, 'extract');
		$url = JsonNode::string($summary, 'content_urls', 'desktop', 'page');
		if ($title === null || $extract === null || $url === null) {
			return null;
		}
		return new self(
			title: $title,
			summary: $extract,
			url: $url,
			wikidataId: JsonNode::string($summary, 'wikibase_item'),
			lat: JsonNode::float($summary, 'coordinates', 'lat'),
			lon: JsonNode::float($summary, 'coordinates', 'lon'),
		);
	}

	public function isWithinKm(float $lat, float $lon, float $radiusKm): bool {
		if ($this->lat === null || $this->lon === null) {
			return false;
		}
		return self::distanceKm($this->lat, $this->lon, $lat, $lon) <= $radiusKm;
	}

	/** Great-circle distance (haversine formula). */
	private static function distanceKm(float $lat1, float $lon1, float $lat2, float $lon2): float {
		$deltaLat = deg2rad($lat2 - $lat1);
		$deltaLon = deg2rad($lon2 - $lon1);
		$a = sin($deltaLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($deltaLon / 2) ** 2;
		return 2 * self::EARTH_RADIUS_KM * asin(sqrt($a));
	}
}
