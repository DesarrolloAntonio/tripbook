<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Autofill;

/**
 * What Wikipedia and Wikidata know about a place.
 *
 * @psalm-suppress PossiblyUnusedProperty $lang is only read by json_encode(), for the AI prompt
 */
final readonly class Facts {
	/**
	 * @param string $lang language edition of Wikipedia the page comes from
	 * @param string|null $wikidataId id of the Wikidata item the other facts come from; null when it gave none
	 * @param list<string> $instanceOf Wikidata ids of the place's types (P31)
	 * @param string|null $mainImage Commons file name without the "File:" prefix (P18)
	 * @param string|null $commonsCategory Commons category name without the "Category:" prefix (P373)
	 */
	public function __construct(
		public string $title,
		public string $summary,
		public string $lang,
		public string $pageUrl,
		public ?string $wikidataId,
		public ?string $website,
		public ?float $lat,
		public ?float $lon,
		public array $instanceOf,
		public ?string $commonsCategory,
		public ?string $mainImage,
	) {
	}
}
