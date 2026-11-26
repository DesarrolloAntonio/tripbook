<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Autofill;

/**
 * What Wikipedia and Wikidata know about a place.
 *
 * @psalm-suppress PossiblyUnusedProperty read by the autofill service that gathers the facts
 */
final readonly class Facts {
	/**
	 * @param string $lang language edition of Wikipedia the page comes from
	 * @param list<string> $instanceOf Wikidata ids of the place's types (P31)
	 * @param string|null $mainImage Commons file name without the "File:" prefix (P18)
	 * @param string|null $commonsCategory Commons category name without the "Category:" prefix (P373)
	 */
	public function __construct(
		public string $title,
		public string $summary,
		public string $lang,
		public string $pageUrl,
		public ?string $website,
		public ?float $lat,
		public ?float $lon,
		public array $instanceOf,
		public ?string $commonsCategory,
		public ?string $mainImage,
	) {
	}
}
