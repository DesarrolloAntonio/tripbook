/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { BuiltInCategory } from '../api/types.ts'

import { t } from '@nextcloud/l10n'

export const MIN_RATING = 1

export const MAX_RATING = 5

// The limits of PlaceValidator, for messages and client-side shortening.
export const MAX_NAME_LENGTH = 255

export const MAX_LOCATION_TEXT_LENGTH = 255

export const MAX_TAGS = 50

export const MAX_TAG_LENGTH = 64

export const MAX_DESCRIPTION_LENGTH = 100_000

/** The name of a built-in category for one place, as in "Hotel" (cards, sidebar, form). */
export function categoryName(category: BuiltInCategory): string {
	const names: Record<BuiltInCategory, string> = {
		general: t('tripbook', 'General'),
		place: t('tripbook', 'Place'),
		hotel: t('tripbook', 'Hotel'),
		tour: t('tripbook', 'Tour'),
		route: t('tripbook', 'Route'),
	}
	return names[category]
}

/** The plural name of a built-in category, as in "Hotels" (navigation and filters). */
export function categoryPlural(category: BuiltInCategory): string {
	const names: Record<BuiltInCategory, string> = {
		general: t('tripbook', 'General'),
		place: t('tripbook', 'Places'),
		hotel: t('tripbook', 'Hotels'),
		tour: t('tripbook', 'Tours'),
		route: t('tripbook', 'Routes'),
	}
	return names[category]
}
