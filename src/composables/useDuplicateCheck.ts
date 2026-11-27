/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { MaybeRefOrGetter } from 'vue'
import type { PlaceSummary } from '../api/types.ts'

import { computed, toValue, watch } from 'vue'
import { listPlaces } from '../api/places.ts'
import { logger } from '../logger.ts'
import { usePlacesStore } from '../stores/places.ts'
import { isPossibleDuplicate } from '../utils/duplicates.ts'
import { useDebouncedLookup } from './useDebouncedLookup.ts'

export const DUPLICATE_SEARCH_DEBOUNCE_MS = 400

/** The search finds every place whose name contains the typed one; a few are enough to warn. */
const DUPLICATE_SEARCH_LIMIT = 20

async function searchByName(search: string): Promise<PlaceSummary[]> {
	return (await listPlaces({ search }, DUPLICATE_SEARCH_LIMIT, 0)).items
}

function uniqueById(places: PlaceSummary[]): PlaceSummary[] {
	return [...new Map(places.map((place) => [place.id, place])).values()]
}

/**
 * The existing places that a new place with this name (and coordinates, once known) may
 * duplicate: those found by searching the name, plus those already listed (they catch names
 * that contain the new one, which the search does not).
 */
export function useDuplicateCheck(
	name: MaybeRefOrGetter<string>,
	latitude: MaybeRefOrGetter<number | null> = null,
	longitude: MaybeRefOrGetter<number | null> = null,
) {
	const places = usePlacesStore()
	// Only a warning: a failed search must not stop or disturb creating the place.
	const { results, request } = useDebouncedLookup(searchByName, DUPLICATE_SEARCH_DEBOUNCE_MS, (error) => {
		logger.warn('Could not look for duplicate places', { error })
	})

	watch(() => toValue(name).trim(), request, { immediate: true })

	const matches = computed(() => {
		const candidate = { name: toValue(name), latitude: toValue(latitude), longitude: toValue(longitude) }
		return uniqueById([...results.value, ...places.items, ...places.mapItems])
			.filter((place) => isPossibleDuplicate(place, candidate))
	})

	return { matches }
}
