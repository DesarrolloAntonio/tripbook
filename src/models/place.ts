/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Category, PlaceStatus } from '../api/types.ts'

import { t } from '@nextcloud/l10n'

/** In display order; the same values as PlaceValidator::CATEGORIES. */
export const CATEGORIES: readonly Category[] = ['general', 'place', 'hotel', 'tour', 'route']

export const PLACE_STATUSES: readonly PlaceStatus[] = ['planned', 'visited']

export const MIN_RATING = 1

export const MAX_RATING = 5

/** The plural name of a category, as in "Hotels". */
export function categoryPlural(category: Category): string {
	const names: Record<Category, string> = {
		general: t('tripbook', 'General'),
		place: t('tripbook', 'Places'),
		hotel: t('tripbook', 'Hotels'),
		tour: t('tripbook', 'Tours'),
		route: t('tripbook', 'Routes'),
	}
	return names[category]
}
