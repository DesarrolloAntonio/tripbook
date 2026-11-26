/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { NewPlace, PlaceFilter } from '../api/places.ts'
import type { Place, PlaceFields, PlaceSummary, PlaceTravel } from '../api/types.ts'

import { defineStore } from 'pinia'
import { computed, ref, shallowRef } from 'vue'
import { createPlace, deletePlace, getPlace, listPlaces, updatePlace } from '../api/places.ts'
import { toRouteQuery } from '../models/placeQuery.ts'
import { useStatsStore } from './stats.ts'

export const PLACES_PAGE_SIZE = 200

/** The server recalculates the drive time when the coordinates moved; until then it is pending. */
const PENDING_TRAVEL: PlaceTravel = { durationS: null, distanceM: null, status: 'pending' }

function travelAfterUpdate(before: PlaceSummary, after: Place): PlaceTravel | null {
	const moved = before.latitude !== after.latitude || before.longitude !== after.longitude
	return moved ? PENDING_TRAVEL : before.travel
}

/** The listed places (grid and map) for the current query, plus full places cached by id. */
export const usePlacesStore = defineStore('places', () => {
	const query = ref<PlaceFilter>({})
	// shallowRef: hundreds of summaries are replaced, never mutated in place.
	const items = shallowRef<PlaceSummary[]>([])
	const hiddenNoTravel = ref(0)
	const loading = ref(false)
	const loaded = ref(false)
	const hasMore = ref(true)
	const byId = ref<Record<string, Place>>({})
	// Each reset starts a new generation; pages of an older one are dropped.
	let generation = 0

	const routeQuery = computed(() => toRouteQuery(query.value))

	function setQuery(filter: PlaceFilter): void {
		query.value = filter
	}

	/**
	 * Loads the next page, or the first one when `reset` (dropping what was listed). A request
	 * superseded by a newer reset is dropped, its failure included: nobody waits for it anymore.
	 */
	async function loadPage(reset: boolean): Promise<void> {
		if (reset) {
			generation++
		} else if (loading.value || !hasMore.value) {
			return
		}
		const requested = generation
		const isCurrent = () => requested === generation
		const offset = reset ? 0 : items.value.length
		loading.value = true
		try {
			const page = await listPlaces(query.value, PLACES_PAGE_SIZE, offset)
			if (isCurrent()) {
				items.value = reset ? page.items : [...items.value, ...page.items]
				hiddenNoTravel.value = page.hiddenNoTravel
				hasMore.value = page.items.length === PLACES_PAGE_SIZE
				loaded.value = true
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

	async function fetchOne(id: string): Promise<Place> {
		const place = await getPlace(id)
		remember(place)
		return place
	}

	async function create(place: NewPlace): Promise<Place> {
		const created = await createPlace(place)
		remember(created)
		void useStatsStore().reload()
		return created
	}

	/** Saves the given fields based on `version`; a 412 ApiError carries the current place. */
	async function update(id: string, fields: Partial<PlaceFields>, version: number): Promise<Place> {
		const updated = await updatePlace(id, fields, version)
		remember(updated)
		items.value = items.value.map((item) => item.id === id ? { ...updated, travel: travelAfterUpdate(item, updated) } : item)
		void useStatsStore().reload()
		return updated
	}

	async function remove(id: string): Promise<void> {
		await deletePlace(id)
		forget(id)
		items.value = items.value.filter((item) => item.id !== id)
		void useStatsStore().reload()
	}

	function remember(place: Place): void {
		byId.value = { ...byId.value, [place.id]: place }
	}

	function forget(id: string): void {
		const others = { ...byId.value }
		delete others[id]
		byId.value = others
	}

	return { query, items, hiddenNoTravel, loading, loaded, hasMore, byId, routeQuery, setQuery, loadPage, fetchOne, create, update, remove }
})
