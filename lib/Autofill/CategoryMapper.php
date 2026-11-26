<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Autofill;

/**
 * Turns the Wikidata "instance of" ids of a place into a Tripbook category.
 *
 * @psalm-suppress UnusedClass used by the autofill service
 */
final class CategoryMapper {
	public const string DEFAULT_CATEGORY = 'general';

	private const array CATEGORY_BY_TYPE = [
		// Accommodation
		'Q27686' => 'hotel', // hotel

		// Walks
		'Q2143825' => 'route', // hiking trail
		'Q628179' => 'route', // trail

		// Things to see and towns
		'Q570116' => 'place', // tourist attraction
		'Q44613' => 'place', // monastery
		'Q23413' => 'place', // castle
		'Q22698' => 'place', // park
		'Q34038' => 'place', // waterfall
		'Q532' => 'place', // village
		'Q515' => 'place', // city
	];

	/**
	 * @param list<string> $instanceOf Wikidata ids; the first one with a known category decides
	 */
	public function map(array $instanceOf): string {
		foreach ($instanceOf as $typeId) {
			if (isset(self::CATEGORY_BY_TYPE[$typeId])) {
				return self::CATEGORY_BY_TYPE[$typeId];
			}
		}
		return self::DEFAULT_CATEGORY;
	}
}
