/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { LimitedItems } from '../api/paging.ts'
import type { NewPlace, PlaceFilter } from '../api/places.ts'
import type { Place, PlaceFields, PlaceSummary, PlaceTravel } from '../api/types.ts'
import type { ListedPlaces } from './listRequests.ts'

import { defineStore } from 'pinia'
import { computed, ref, shallowRef } from 'vue'
import { conflictingEntity } from '../api/http.ts'
import { fetchRange, fetchUpTo } from '../api/paging.ts'
import { createPlace, deletePlace, getPlace, listPlaces, updatePlace } from '../api/places.ts'
import { t } from '../l10n.ts'
import { toRouteQuery } from '../models/placeQuery.ts'
import { sameTag } from '../models/tags.ts'
import { reportError } from '../reportError.ts'
import { createListRequests } from './listRequests.ts'
import { useStatsStore } from './stats.ts'
import { useTagsStore } from './tags.ts'

export const PLACES_PAGE_SIZE = 200

/** The map draws at most this many places; beyond it the view says so. */
export const MAX_MAP_PLACES = 2000

/** The server recalculates the drive time when the coordinates moved; until then it is pending. */
const PENDING_TRAVEL: PlaceTravel = { durationS: null, distanceM: null, status: 'pending' }

/** The drive time a listed place shows after an update, until the list is loaded again. */
function travelAfterUpdate(before: PlaceSummary, after: Place): PlaceTravel | null {
	if (after.latitude === null || after.longitude === null) {
		return null
	}
	const moved = before.latitude !== after.latitude || before.longitude !== after.longitude
	return moved ? PENDING_TRAVEL : before.travel
}

/**
 * The places of the grid (`items`, lazily paged for `query`) and of the map (`mapItems`: every
 * match of one filter, up to MAX_MAP_PLACES), plus full places cached by id. Each list has its
 * own requests, so switching views never mixes their results. Edits and removals keep both
 * lists in sync.
 */
export const usePlacesStore = defineStore('places', () => {
	const query = ref<PlaceFilter>({})
	// shallowRef: hundreds of summaries are replaced, never mutated in place.
	const items = shallowRef<PlaceSummary[]>([])
	const hasMore = ref(true)
	const grid = createListRequests()
	const mapItems = shallowRef<PlaceSummary[]>([])
	const mapTruncated = ref(false)
	const map = createListRequests()
	const byId = ref<Record<string, Place>>({})

	// An edited place stays listed where it was, though it may match the filter no longer or
	// sort elsewhere: the server then counts the places after it from another offset.
	let shifted = false

	const routeQuery = computed(() => toRouteQuery(query.value))
	const loaded = computed(() => grid.loadedFor.value !== null)

	function setQuery(filter: PlaceFilter): void {
		query.value = filter
	}

	/** Lists `filter` in the grid: its first page is loaded unless the grid already lists that filter. */
	async function listInGrid(filter: PlaceFilter): Promise<void> {
		setQuery(filter)
		if (grid.isLoadedFor(filter)) {
			grid.keep()
		} else {
			await loadPage(true)
		}
	}

	/** Lists `filter` on the map: its places are loaded unless the map already lists that filter. */
	async function listOnMap(filter: PlaceFilter): Promise<void> {
		if (map.isLoadedFor(filter)) {
			map.keep()
		} else {
			await loadAllForMap(filter)
		}
	}

	/**
	 * Loads the next page, or the first one when `reset` (dropping what was listed). After an
	 * edit the listed places are read again with it: see `shifted`.
	 */
	async function loadPage(reset: boolean): Promise<void> {
		if (!reset && (grid.loading.value || !hasMore.value)) {
			return
		}
		const filter = query.value
		const kept = reset || shifted ? [] : items.value
		const wanted = (reset ? 0 : items.value.length) + PLACES_PAGE_SIZE - kept.length
		await grid.request(filter, reset, () => listRange(filter, kept.length, wanted), (range) => {
			items.value = [...kept, ...range.items]
			hasMore.value = range.items.length === wanted
			shifted = false
		})
	}

	async function listRange(filter: PlaceFilter, offset: number, count: number): Promise<ListedPlaces & { items: PlaceSummary[] }> {
		let hiddenNoTravel = 0
		const items = await fetchRange(async (limit, from) => {
			const page = await listPlaces(filter, limit, from)
			hiddenNoTravel = page.hiddenNoTravel
			return page.items
		}, offset, count)
		return { items, hiddenNoTravel }
	}

	/** Loads every place matching `filter` for the map, instead of the grid's pages. */
	async function loadAllForMap(filter: PlaceFilter): Promise<void> {
		await map.request(filter, true, () => listAllForMap(filter), (result) => {
			mapItems.value = result.items
			mapTruncated.value = result.truncated
		})
	}

	async function listAllForMap(filter: PlaceFilter): Promise<LimitedItems<PlaceSummary> & ListedPlaces> {
		let hiddenNoTravel = 0
		const result = await fetchUpTo(async (limit, offset) => {
			const page = await listPlaces(filter, limit, offset)
			hiddenNoTravel = page.hiddenNoTravel
			return page.items
		}, MAX_MAP_PLACES)
		return { ...result, hiddenNoTravel }
	}

	/** Lists the loaded lists again, e.g. after creating a place that may match their filters. */
	async function relist(): Promise<void> {
		await Promise.all([relistGrid(), relistMap()])
	}

	async function relistGrid(): Promise<void> {
		if (loaded.value) {
			await loadPage(true)
		}
	}

	async function relistMap(): Promise<void> {
		if (map.loadedFor.value !== null) {
			await loadAllForMap(map.loadedFor.value)
		}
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

	/** Shows a place as the server has it now, wherever it is listed. */
	function replace(place: Place): void {
		remember(place)
		shifted = true
		patchLists((list) => list.map((item) => item.id === place.id ? { ...place, travel: travelAfterUpdate(item, place) } : item))
	}

	/** The server moved the places of a deleted category to general: the lists and the cached places are read again. */
	function reloadAfterCategoryRemoved(categoryId: string): Promise<void> {
		return reloadAfterServerChange((place) => place.category === categoryId)
	}

	/** The server renamed or removed a tag on its places: the lists and the cached places are read again. */
	function reloadAfterTagRewrite(tag: string): Promise<void> {
		return reloadAfterServerChange((place) => place.tags.some((candidate) => sameTag(candidate, tag)))
	}

	/**
	 * The server changed many places at once; `changed` tells the cached ones it may have changed.
	 * The change is made by then: failing to read it is told, not thrown to who made it.
	 */
	async function reloadAfterServerChange(changed: (place: Place) => boolean): Promise<void> {
		const cached = Object.values(byId.value).filter(changed)
		try {
			await Promise.all([relist(), ...cached.map((place) => refresh(place.id))])
		} catch (error) {
			reportError(t('tripbook', 'Could not load the places'), error)
		}
	}

	/** Drops a place taken out of a collection from the lists showing that collection. */
	function dropFromCollection(placeId: string, collectionId: string): void {
		const withoutPlace = (list: PlaceSummary[]) => list.filter((item) => item.id !== placeId)
		if (grid.loadedFor.value?.collection === collectionId) {
			items.value = withoutPlace(items.value)
		}
		if (map.loadedFor.value?.collection === collectionId) {
			mapItems.value = withoutPlace(mapItems.value)
		}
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

	return {
		query,
		items,
		hiddenNoTravel: grid.hiddenNoTravel,
		loading: grid.loading,
		loaded,
		hasMore,
		mapItems,
		mapTruncated,
		mapHiddenNoTravel: map.hiddenNoTravel,
		byId,
		routeQuery,
		setQuery,
		listInGrid,
		listOnMap,
		loadPage,
		loadAllForMap,
		relist,
		isGridLoadedFor: grid.isLoadedFor,
		isMapLoadedFor: map.isLoadedFor,
		summaryOf,
		fetchOne,
		refresh,
		create,
		update,
		remove,
		replace,
		dropFromCollection,
		reloadAfterCategoryRemoved,
		reloadAfterTagRewrite,
	}
})
