<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Autofill;

use OCA\Tripbook\Service\Distance;

/**
 * The page summary Wikipedia returns for an article.
 */
final readonly class WikipediaPage {
	private const string DISAMBIGUATION = 'disambiguation';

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
		// A disambiguation page lists articles; it is about no place.
		if ($title === null || $extract === null || $url === null || JsonNode::string($summary, 'type') === self::DISAMBIGUATION) {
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

	public function isLocated(): bool {
		return $this->lat !== null && $this->lon !== null;
	}

	public function isWithinKm(float $lat, float $lon, float $radiusKm): bool {
		if ($this->lat === null || $this->lon === null) {
			return false;
		}
		return Distance::metres($this->lat, $this->lon, $lat, $lon) <= $radiusKm * 1000;
	}
}
