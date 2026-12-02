/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Category, CategoryKey, PlaceSort, PlaceStatus, SortOrder } from '../api/types.ts'
import type { CategoryLook } from './category.ts'

import { n, t } from '@nextcloud/l10n'
import { BUILT_IN_CATEGORIES, PLACE_STATUSES } from '../api/types.ts'
import { formatDuration } from '../utils/formatTravel.ts'
import { categoryLook } from './category.ts'
import { MAX_RATING, MIN_RATING } from './place.ts'

export interface Option<T> {
	value: T
	label: string
	/** Drawn before the label: the icon of a category. */
	look?: CategoryLook
}

const SECONDS_PER_HOUR = 3600

/** The "max drive time" choices, in hours; no choice means any. */
const DRIVE_HOURS = [1, 2, 3, 4]

export function statusLabel(status: PlaceStatus): string {
	return status === 'visited' ? t('tripbook', 'Visited') : t('tripbook', 'Planned')
}

export function ratingLabel(minRating: number): string {
	return n('tripbook', '%n star or more', '%n stars or more', minRating)
}

export function driveTimeLabel(maxSeconds: number): string {
	return t('tripbook', 'Up to {duration}', { duration: formatDuration(maxSeconds) })
}

/** The built-in categories, then the user's own (`custom`, in the given order). */
function categoryChoices(custom: readonly Category[]): { value: CategoryKey, look: CategoryLook }[] {
	return [
		...BUILT_IN_CATEGORIES.map((value) => ({ value, look: categoryLook(value) })),
		...custom.map((category) => ({ value: category.id, look: categoryLook(category.id, category) })),
	]
}

/** The categories to filter by, named in the plural ("Hotels"). */
export function categoryFilterOptions(custom: readonly Category[]): Option<CategoryKey>[] {
	return categoryChoices(custom).map(({ value, look }) => ({ value, label: look.plural, look }))
}

/** The categories to choose one from, named in the singular ("Hotel"). */
export function categoryOptions(custom: readonly Category[]): Option<CategoryKey>[] {
	return categoryChoices(custom).map(({ value, look }) => ({ value, label: look.label, look }))
}

export function statusOptions(): Option<PlaceStatus>[] {
	return PLACE_STATUSES.map((value) => ({ value, label: statusLabel(value) }))
}

export function ratingOptions(): Option<number>[] {
	const ratings = Array.from({ length: MAX_RATING - MIN_RATING + 1 }, (_, index) => MIN_RATING + index)
	return ratings.map((value) => ({ value, label: ratingLabel(value) }))
}

export function driveTimeOptions(): Option<number>[] {
	return DRIVE_HOURS.map((hours) => hours * SECONDS_PER_HOUR).map((value) => ({ value, label: driveTimeLabel(value) }))
}

export interface SortChoice {
	sort: PlaceSort
	/** The order that makes the sort useful: best first for rating and recency. */
	order: SortOrder
	label: string
}

export function sortChoices(): SortChoice[] {
	return [
		{ sort: 'name', order: 'asc', label: t('tripbook', 'Name') },
		{ sort: 'updated', order: 'desc', label: t('tripbook', 'Recently updated') },
		{ sort: 'rating', order: 'desc', label: t('tripbook', 'Rating') },
		{ sort: 'travel', order: 'asc', label: t('tripbook', 'Drive time') },
	]
}
