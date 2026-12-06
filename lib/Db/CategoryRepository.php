<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Db;

use OCA\Tripbook\Service\SearchText;

/**
 * @template-extends SyncRepository<Category>
 */
final class CategoryRepository extends SyncRepository {
	public const string entityClass = Category::class;

	/**
	 * The user's live categories ordered by name then id, one page. The names are sorted in
	 * PHP: the databases do not agree on their order.
	 *
	 * @return list<Category>
	 */
	public function page(string $userId, int $limit, int $offset): array {
		return array_slice(SearchText::sortedByName($this->findAllLive($userId), static fn (Category $category): string => $category->name), $offset, $limit);
	}
}
