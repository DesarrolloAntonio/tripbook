<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Service;

use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCP\IL10N;

/**
 * The names of the place categories in the user's language, as the web UI words them.
 */
final class CategoryLabels {
	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}

	/** "Hotel"; empty for a category this version does not know. */
	public function name(string $category): string {
		return match ($category) {
			PlaceValidator::CATEGORY_GENERAL => $this->l10n->t('General'),
			PlaceValidator::CATEGORY_PLACE => $this->l10n->t('Place'),
			PlaceValidator::CATEGORY_HOTEL => $this->l10n->t('Hotel'),
			PlaceValidator::CATEGORY_TOUR => $this->l10n->t('Tour'),
			PlaceValidator::CATEGORY_ROUTE => $this->l10n->t('Route'),
			default => '',
		};
	}
}
