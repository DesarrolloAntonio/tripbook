/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Category } from '../api/types.ts'

import { t } from '@nextcloud/l10n'

export const MIN_RATING = 1

export const MAX_RATING = 5

// The limits of PlaceValidator, for messages and client-side shortening.
export const MAX_NAME_LENGTH = 255

export const MAX_LOCATION_TEXT_LENGTH = 255

export const MAX_TAGS = 50

export const MAX_TAG_LENGTH = 64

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
