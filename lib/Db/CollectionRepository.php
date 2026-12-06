<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCA\Tripbook\Service\SearchText;

/**
 * @template-extends SyncRepository<Collection>
 */
final class CollectionRepository extends SyncRepository {
	public const string entityClass = Collection::class;

	/**
	 * The user's live collections ordered by name then id, one page. $search is a substring of
	 * the name or description, however capitalised or accented. Text is compared in PHP: the
	 * databases do not agree on it.
	 *
	 * @return list<Collection>
	 */
	public function search(string $userId, ?string $search, int $limit, int $offset): array {
		$collections = $this->findAllLive($userId);
		if ($search !== null && $search !== '') {
			$collections = array_values(array_filter(
				$collections,
				static fn (Collection $collection): bool => SearchText::mentions($collection->name, $search) || SearchText::mentions($collection->description, $search),
			));
		}
		return array_slice(SearchText::sortedByName($collections, static fn (Collection $collection): string => $collection->name), $offset, $limit);
	}
}
