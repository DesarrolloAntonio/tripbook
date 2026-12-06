<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

/**
 * Text as searches see it.
 */
final class SearchText {
	/**
	 * Lower case and without accents: what text is compared by when searching and sorting, so
	 * that "avila" finds "Ávila" and sorts next to it.
	 */
	public static function fold(string $text): string {
		$decomposed = \Normalizer::normalize($text, \Normalizer::FORM_D);
		return mb_strtolower((string)preg_replace('/\p{Mn}+/u', '', $decomposed === false ? $text : $decomposed));
	}

	/** Whether the text mentions what is searched for, however either is capitalised or accented. */
	public static function mentions(?string $text, string $search): bool {
		return $text !== null && str_contains(self::fold($text), self::fold($search));
	}

	/**
	 * Sorted by name as a person reads it: "avila", "Ávila" and "Zaragoza" in that order, which
	 * no two databases agree on. Equal names keep the order they came in.
	 *
	 * @template T
	 * @param list<T> $items
	 * @param callable(T): string $name
	 * @return list<T>
	 */
	public static function sortedByName(array $items, callable $name, bool $descending = false): array {
		$keys = array_map(self::fold(...), array_map($name, $items));
		uksort($items, static fn (int $a, int $b): int => ($descending ? strcmp($keys[$b], $keys[$a]) : strcmp($keys[$a], $keys[$b])) ?: $a <=> $b);
		return array_values($items);
	}

	/** Lower case and single spaces, so that the same search typed differently is the same key. */
	public static function normalize(string $text): string {
		return trim((string)preg_replace('/\s+/u', ' ', mb_strtolower($text)));
	}
}
