/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PlaceSummary } from '../api/types.ts'

type Covered = Pick<PlaceSummary, 'id' | 'coverPhotoId'>
export type WithCover<T extends Covered> = T & { coverPhotoId: string }

/** How many covers the banner shows in turn. */
export const BANNER_SLIDE_COUNT = 5

function hasCover<T extends Covered>(place: T): place is WithCover<T> {
	return place.coverPhotoId !== null
}

/** The items in a random order (Fisher–Yates). */
function shuffled<T>(items: readonly T[], random: () => number): T[] {
	const result = [...items]
	for (let index = result.length - 1; index > 0; index--) {
		const other = Math.floor(random() * (index + 1))
		const item = result[index] as T
		result[index] = result[other] as T
		result[other] = item
	}
	return result
}

/**
 * The places whose covers the banner shows: those shown so far that are still listed with a
 * cover, in the same order, so that the slides do not change on every page or edit; then random
 * places with a cover, up to `count`.
 */
export function pickBannerPlaces<T extends Covered>(
	places: readonly T[],
	currentIds: readonly string[],
	count: number = BANNER_SLIDE_COUNT,
	random: () => number = Math.random,
): WithCover<T>[] {
	const withCover = places.filter(hasCover)
	const kept = currentIds
		.map((id) => withCover.find((place) => place.id === id))
		.filter((place): place is WithCover<T> => place !== undefined)
	const others = shuffled(withCover.filter((place) => !currentIds.includes(place.id)), random)
	return [...kept, ...others].slice(0, count)
}
