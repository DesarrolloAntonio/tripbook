/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PlaceFilter } from '../api/places.ts'

import { ref, shallowRef } from 'vue'
import { samePlaceQuery } from '../models/placeQuery.ts'

/** What every listing request reports besides its places. */
export interface ListedPlaces {
	/** Places the drive-time filter dropped only because their drive time is unknown. */
	hiddenNoTravel: number
}

/**
 * The request state of one list of places: whether it is loading, the filter its places were
 * listed for and the places that filter hid. A reset supersedes the older requests of the same
 * list (their results and failures are dropped); other lists are not affected.
 */
export function createListRequests() {
	const loading = ref(false)
	const hiddenNoTravel = ref(0)
	// The filter of the listed places; null before the first load.
	const loadedFor = shallowRef<PlaceFilter | null>(null)
	let generation = 0

	function isLoadedFor(filter: PlaceFilter): boolean {
		return loadedFor.value !== null && samePlaceQuery(filter, loadedFor.value)
	}

	/** Lists `filter` with `fetch` and hands the result to `apply`, unless a newer reset came first. */
	async function request<T extends ListedPlaces>(filter: PlaceFilter, reset: boolean, fetch: () => Promise<T>, apply: (result: T) => void): Promise<void> {
		if (reset) {
			generation++
		}
		const requested = generation
		const isCurrent = () => requested === generation
		loading.value = true
		try {
			const result = await fetch()
			if (isCurrent()) {
				apply(result)
				hiddenNoTravel.value = result.hiddenNoTravel
				loadedFor.value = filter
			}
		} catch (error) {
			if (isCurrent()) {
				throw error
			}
		} finally {
			if (isCurrent()) {
				loading.value = false
			}
		}
	}

	return { loading, hiddenNoTravel, loadedFor, isLoadedFor, request }
}
