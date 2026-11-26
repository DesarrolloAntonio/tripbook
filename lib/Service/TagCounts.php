<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\PlaceRepository;

/**
 * How many live places carry each tag.
 */
final class TagCounts {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly PlaceRepository $places,
	) {
	}

	/**
	 * Tags that differ only in case are one tag, shown in its most frequent spelling (a tie
	 * goes to the spelling that sorts last, i.e. lowercase before capitals). A place that
	 * repeats a tag in different cases counts once. Most used first, then by name.
	 *
	 * @return list<array{tag: string, count: int}>
	 */
	public function forUser(string $userId): array {
		/** @var array<string, array<string, int>> $spellingsByTag uses of each spelling, by lowercased tag */
		$spellingsByTag = [];
		/** @var array<string, int> $placesByTag */
		$placesByTag = [];
		foreach ($this->places->findTagLists($userId) as $tags) {
			$countedForPlace = [];
			foreach ($tags as $tag) {
				$key = mb_strtolower($tag);
				$spellingsByTag[$key][$tag] = ($spellingsByTag[$key][$tag] ?? 0) + 1;
				if (!isset($countedForPlace[$key])) {
					$countedForPlace[$key] = true;
					$placesByTag[$key] = ($placesByTag[$key] ?? 0) + 1;
				}
			}
		}

		$counts = [];
		foreach ($placesByTag as $key => $count) {
			$counts[] = ['tag' => self::mostFrequentSpelling($spellingsByTag[$key]), 'count' => $count];
		}
		usort($counts, static fn (array $a, array $b): int => [$b['count'], $a['tag']] <=> [$a['count'], $b['tag']]);
		return $counts;
	}

	/** @param array<string, int> $uses uses by spelling, not empty */
	private static function mostFrequentSpelling(array $uses): string {
		uksort($uses, static fn (string $a, string $b): int => strcmp($b, $a));
		arsort($uses);
		return (string)array_key_first($uses);
	}
}
