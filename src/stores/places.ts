/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { NewPlace, PlaceFilter } from '../api/places.ts'
import type { Place, PlaceFields, PlaceSummary, PlaceTravel } from '../api/types.ts'
import type { ViewMode } from '../routeNames.ts'

import { defineStore } from 'pinia'
import { computed, ref, shallowRef } from 'vue'
import { conflictingEntity } from '../api/http.ts'
import { fetchUpTo } from '../api/paging.ts'
import { createPlace, deletePlace, getPlace, listPlaces, updatePlace } from '../api/places.ts'
import { samePlaceQuery, toRouteQuery } from '../models/placeQuery.ts'
import { useStatsStore } from './stats.ts'
import { useTagsStore } from './tags.ts'

export const PLACES_PAGE_SIZE = 200

/** The map draws at most this many places; beyond it the view says so. */
export const MAX_MAP_PLACES = 2000

/** The server recalculates the drive time when the coordinates moved; until then it is pending. */
const PENDING_TRAVEL: PlaceTravel = { durationS: null, distanceM: null, status: 'pending' }

function travelAfterUpdate(before: PlaceSummary, after: Place): PlaceTravel | null {
	const moved = before.latitude !== after.latitude || before.longitude !== after.longitude
	return moved ? PENDING_TRAVEL : before.travel
}

/**
 * The places of the grid (`items`, lazily paged for `query`) and of the map (`mapItems`: every
 * match of one filter, up to MAX_MAP_PLACES), plus full places cached by id. Edits and
 * removals keep both lists in sync.
 */
export const usePlacesStore = defineStore('places', () => {
	const query = ref<PlaceFilter>({})
	// shallowRef: hundreds of summaries are replaced, never mutated in place.
	const items = shallowRef<PlaceSummary[]>([])
	const hiddenNoTravel = ref(0)
	const loading = ref(false)
	const loaded = ref(false)
	const hasMore = ref(true)
	const mapItems = shallowRef<PlaceSummary[]>([])
	const mapTruncated = ref(false)
	// The filter `mapItems` was loaded for; null before the first map load.
	const mapQuery = shallowRef<PlaceFilter | null>(null)
	const byId = ref<Record<string, Place>>({})
	// Each reset starts a new generation; pages of an older one are dropped.
	let generation = 0

	const routeQuery = computed(() => toRouteQuery(query.value))

	function setQuery(filter: PlaceFilter): void {
		query.value = filter
	}

	/** Starts a request; it stays current until a newer reset or map load supersedes it. */
	function trackRequest(supersede: boolean): () => boolean {
		if (supersede) {
			generation++
		}
		const requested = generation
		return () => requested === generation
	}

	/** Runs `work` while `loading`; a superseded request resolves silently, its failure included. */
	async function settle(isCurrent: () => boolean, work: () => Promise<void>): Promise<void> {
		loading.value = true
		try {
			await work()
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

	/** Loads the next page, or the first one when `reset` (dropping what was listed). */
	async function loadPage(reset: boolean): Promise<void> {
		if (!reset && (loading.value || !hasMore.value)) {
			return
		}
		const isCurrent = trackRequest(reset)
		const offset = reset ? 0 : items.value.length
		await settle(isCurrent, async () => {
			const page = await listPlaces(query.value, PLACES_PAGE_SIZE, offset)
			if (isCurrent()) {
				items.value = reset ? page.items : [...items.value, ...page.items]
				hiddenNoTravel.value = page.hiddenNoTravel
				hasMore.value = page.items.length === PLACES_PAGE_SIZE
				loaded.value = true
			}
		})
	}

	/** Loads every place matching `filter` for the map, instead of the grid's pages. */
	async function loadAllForMap(filter: PlaceFilter): Promise<void> {
		const isCurrent = trackRequest(true)
		await settle(isCurrent, async () => {
			let hidden = 0
			const result = await fetchUpTo(async (limit, offset) => {
				const page = await listPlaces(filter, limit, offset)
				hidden = page.hiddenNoTravel
				return page.items
			}, MAX_MAP_PLACES)
			if (isCurrent()) {
				mapItems.value = result.items
				mapTruncated.value = result.truncated
				hiddenNoTravel.value = hidden
				mapQuery.value = filter
			}
		})
	}

	/** Lists the places of `view` again (if it was loaded), e.g. after creating one that may match its filter. */
	async function relist(view: ViewMode): Promise<void> {
		if (view === 'map') {
			if (mapQuery.value !== null) {
				await loadAllForMap(mapQuery.value)
			}
		} else if (loaded.value) {
			await loadPage(true)
		}
	}

	function isMapLoadedFor(filter: PlaceFilter): boolean {
		return mapQuery.value !== null && samePlaceQuery(filter, mapQuery.value)
	}

	/** The listed summary of a place (it carries the drive time), from either list. */
	function summaryOf(id: string): PlaceSummary | undefined {
		return items.value.find((item) => item.id === id) ?? mapItems.value.find((item) => item.id === id)
	}

	async function fetchOne(id: string): Promise<Place> {
		const place = await getPlace(id)
		remember(place)
		return place
	}

	/** Takes the server's current place into the cache and the lists (photo writes change it). */
	async function refresh(id: string): Promise<void> {
		replace(await getPlace(id))
	}

	async function create(place: NewPlace): Promise<Place> {
		const created = await createPlace(place)
		remember(created)
		refreshAfterWrite()
		return created
	}

	/**
	 * Saves the given fields based on `version`. On a 412 the store takes the server's place
	 * (so the next edit is based on it) and rethrows.
	 */
	async function update(id: string, fields: Partial<PlaceFields>, version: number): Promise<Place> {
		try {
			const updated = await updatePlace(id, fields, version)
			replace(updated)
			refreshAfterWrite()
			return updated
		} catch (error) {
			const latest = conflictingEntity<Place>(error, id)
			if (latest !== undefined) {
				replace(latest)
			}
			throw error
		}
	}

	async function remove(id: string): Promise<void> {
		await deletePlace(id)
		forget(id)
		patchLists((list) => list.filter((item) => item.id !== id))
		refreshAfterWrite()
	}

	/** A write changes the navigation counters and may add or drop tags. */
	function refreshAfterWrite(): void {
		void useStatsStore().reload()
		void useTagsStore().reload()
	}

	function replace(place: Place): void {
		remember(place)
		patchLists((list) => list.map((item) => item.id === place.id ? { ...place, travel: travelAfterUpdate(item, place) } : item))
	}

	function patchLists(patch: (list: PlaceSummary[]) => PlaceSummary[]): void {
		items.value = patch(items.value)
		mapItems.value = patch(mapItems.value)
	}

	function remember(place: Place): void {
		byId.value = { ...byId.value, [place.id]: place }
	}

	function forget(id: string): void {
		const others = { ...byId.value }
		delete others[id]
		byId.value = others
	}

	return { query, items, hiddenNoTravel, loading, loaded, hasMore, mapItems, mapTruncated, byId, routeQuery, setQuery, loadPage, loadAllForMap, relist, isMapLoadedFor, summaryOf, fetchOne, refresh, create, update, remove }
})
