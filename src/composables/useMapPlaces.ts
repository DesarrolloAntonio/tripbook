/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Ref } from 'vue'
import type { PlaceFilter } from '../api/places.ts'
import type { PlaceSummary } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { ref, shallowRef, watch } from 'vue'
import { fetchUpTo } from '../api/paging.ts'
import { listPlaces } from '../api/places.ts'
import { samePlaceQuery } from '../models/placeQuery.ts'
import { reportError } from '../reportError.ts'

/** The map draws at most this many places; beyond it the view says so. */
export const MAX_MAP_PLACES = 2000

/**
 * Every place matching `filter` (up to MAX_MAP_PLACES), unlike the grid's lazily loaded pages: a
 * map that showed only the first page would look like the library is smaller than it is. Kept
 * apart from the places store, whose list is the grid's.
 */
export function useMapPlaces(filter: Ref<PlaceFilter>) {
	const places = shallowRef<PlaceSummary[]>([])
	const truncated = ref(false)
	const hiddenNoTravel = ref(0)
	const loaded = ref(false)
	let loadedFilter: PlaceFilter | null = null
	// A slow response of an older filter must not replace a newer one.
	let generation = 0

	async function load(wanted: PlaceFilter): Promise<void> {
		const requested = ++generation
		let hidden = 0
		const result = await fetchUpTo(async (limit, offset) => {
			const page = await listPlaces(wanted, limit, offset)
			hidden = page.hiddenNoTravel
			return page.items
		}, MAX_MAP_PLACES)
		if (requested === generation) {
			places.value = result.items
			truncated.value = result.truncated
			hiddenNoTravel.value = hidden
			loadedFilter = wanted
			loaded.value = true
		}
	}

	// The filter is a new object whenever the URL changes (also by panning): reload only for another filter.
	watch(filter, async (wanted) => {
		if (loadedFilter !== null && samePlaceQuery(wanted, loadedFilter)) {
			return
		}
		try {
			await load(wanted)
		} catch (error) {
			reportError(t('tripbook', 'Could not load the places'), error)
		}
	}, { immediate: true })

	return { places, truncated, hiddenNoTravel, loaded }
}
