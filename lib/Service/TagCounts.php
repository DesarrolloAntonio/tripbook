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
	 * Tags that differ only in case are one tag, shown in its most frequent spelling. Most used
	 * first, then by name.
	 *
	 * @return list<array{tag: string, count: int}>
	 */
	public function forUser(string $userId): array {
		/** @var array<string, array<string, int>> $usesBySpelling uses of each spelling, by lowercased tag */
		$usesBySpelling = [];
		foreach ($this->places->findTagLists($userId) as $tags) {
			foreach (self::distinctIgnoringCase($tags) as $key => $spelling) {
				$usesBySpelling[$key][$spelling] = ($usesBySpelling[$key][$spelling] ?? 0) + 1;
			}
		}

		$counts = [];
		foreach ($usesBySpelling as $uses) {
			$counts[] = ['tag' => self::mostFrequentSpelling($uses), 'count' => array_sum($uses)];
		}
		usort($counts, self::byCountThenName(...));
		return $counts;
	}

	/**
	 * A place counts once for a tag it repeats in different cases; its first spelling is kept.
	 *
	 * @param list<string> $tags
	 * @return array<string, string> lowercased tag => spelling
	 */
	private static function distinctIgnoringCase(array $tags): array {
		$distinct = [];
		foreach ($tags as $tag) {
			$distinct[mb_strtolower($tag)] ??= $tag;
		}
		return $distinct;
	}

	/**
	 * On a tie the spelling that sorts last wins (lowercase before capitals).
	 *
	 * @param array<string, int> $uses uses by spelling, not empty
	 */
	private static function mostFrequentSpelling(array $uses): string {
		$spellings = array_keys($uses);
		usort($spellings, static fn (string $a, string $b): int => [$uses[$b], $b] <=> [$uses[$a], $a]);
		return $spellings[0];
	}

	/**
	 * @param array{tag: string, count: int} $a
	 * @param array{tag: string, count: int} $b
	 */
	private static function byCountThenName(array $a, array $b): int {
		return [$b['count'], mb_strtolower($a['tag'])] <=> [$a['count'], mb_strtolower($b['tag'])];
	}
}
