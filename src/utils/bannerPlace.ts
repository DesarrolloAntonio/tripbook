/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PlaceSummary } from '../api/types.ts'

type Covered = Pick<PlaceSummary, 'id' | 'coverPhotoId'>
export type WithCover<T extends Covered> = T & { coverPhotoId: string }

function hasCover<T extends Covered>(place: T): place is WithCover<T> {
	return place.coverPhotoId !== null
}

/**
 * The place shown in the banner: the one shown so far while it is still listed with a cover,
 * so that the banner does not change on every page or edit; otherwise a random place with a cover.
 * `undefined` when no listed place has a cover.
 */
export function pickBannerPlace<T extends Covered>(
	places: readonly T[],
	currentId: string | undefined,
	random: () => number = Math.random,
): WithCover<T> | undefined {
	const withCover = places.filter(hasCover)
	return withCover.find((place) => place.id === currentId)
		?? withCover[Math.floor(random() * withCover.length)]
}
