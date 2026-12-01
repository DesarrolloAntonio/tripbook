<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Db\Category;
use OCA\Tripbook\Db\CategoryRepository;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCP\IL10N;

/**
 * The names of the place categories: the built-in ones in the user's language, as the web UI
 * words them, and the user's own categories as the user named them.
 */
final class CategoryLabels {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly CategoryRepository $categories,
	) {
	}

	/** "Hotel", or the name of the user's category; empty for a category the user does not have. */
	public function name(string $userId, string $category): string {
		return match ($category) {
			PlaceValidator::CATEGORY_GENERAL => $this->l10n->t('General'),
			PlaceValidator::CATEGORY_PLACE => $this->l10n->t('Place'),
			PlaceValidator::CATEGORY_HOTEL => $this->l10n->t('Hotel'),
			PlaceValidator::CATEGORY_TOUR => $this->l10n->t('Tour'),
			PlaceValidator::CATEGORY_ROUTE => $this->l10n->t('Route'),
			default => $this->custom($userId, $category)?->name ?? '',
		};
	}

	/** The user's live category with this id; null for a built-in key or an unknown id. */
	public function custom(string $userId, string $category): ?Category {
		if (in_array($category, PlaceValidator::CATEGORIES, true)) {
			return null;
		}
		$row = $this->categories->findOwned($userId, $category);
		return $row === null || $row->deleted ? null : $row;
	}
}
