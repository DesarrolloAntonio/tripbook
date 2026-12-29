/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { MAX_PAGE_SIZE } from '../../../src/api/paging.ts'
import { deletePlace, listPlaces, updatePlace } from '../../../src/api/places.ts'
import { MAX_MAP_PLACES, PLACES_PAGE_SIZE, usePlacesStore } from '../../../src/stores/places.ts'
import { aPlace, aSummary, summaries } from '../fixtures.ts'

vi.mock('../../../src/api/places.ts')
vi.mock('../../../src/stores/stats.ts', () => ({ useStatsStore: () => ({ reload: vi.fn() }) }))
vi.mock('../../../src/stores/tags.ts', () => ({ useTagsStore: () => ({ reload: vi.fn() }) }))

type Page = Awaited<ReturnType<typeof listPlaces>>

function deferred<T>() {
	let resolve: (value: T) => void = () => {}
	const promise = new Promise<T>((settle) => {
		resolve = settle
	})
	return { promise, resolve }
}

describe('places store: map list', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
	})

	it('loads every page of the filter, not only the first', async () => {
		vi.mocked(listPlaces)
			.mockResolvedValueOnce({ items: summaries(MAX_PAGE_SIZE), hiddenNoTravel: 4 })
			.mockResolvedValueOnce({ items: summaries(7, MAX_PAGE_SIZE), hiddenNoTravel: 4 })
		const places = usePlacesStore()

		await places.loadAllForMap({ status: 'visited' })

		expect(listPlaces).toHaveBeenNthCalledWith(2, { status: 'visited' }, MAX_PAGE_SIZE, MAX_PAGE_SIZE)
		expect(places.mapItems).toHaveLength(MAX_PAGE_SIZE + 7)
		expect(places.mapTruncated).toBe(false)
		expect(places.mapHiddenNoTravel).toBe(4)
		expect(places.isMapLoadedFor({ status: 'visited' })).toBe(true)
		expect(places.isMapLoadedFor({})).toBe(false)
	})

	it('caps the list and says so when more places exist', async () => {
		const fullPage = { items: summaries(MAX_PAGE_SIZE), hiddenNoTravel: 0 }
		vi.mocked(listPlaces).mockResolvedValue(fullPage)
		const places = usePlacesStore()

		await places.loadAllForMap({})

		expect(places.mapItems).toHaveLength(MAX_MAP_PLACES)
		expect(places.mapTruncated).toBe(true)
	})

	it('keeps the grid list apart from the map list', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: summaries(2), hiddenNoTravel: 0 })
		const places = usePlacesStore()

		await places.loadAllForMap({})

		expect(places.items).toEqual([])
		expect(places.loaded).toBe(false)
	})

	it('lets a grid reload finish when the map loads meanwhile', async () => {
		const gridPage = deferred<Page>()
		vi.mocked(listPlaces)
			.mockReturnValueOnce(gridPage.promise)
			.mockResolvedValueOnce({ items: [aSummary({ id: 'on-map' })], hiddenNoTravel: 5 })
		const places = usePlacesStore()
		places.setQuery({ category: 'hotel' })

		const gridLoad = places.loadPage(true)
		await places.loadAllForMap({ category: 'hotel' })
		gridPage.resolve({ items: [aSummary({ id: 'in-grid' })], hiddenNoTravel: 1 })
		await gridLoad

		expect(places.items.map((place) => place.id)).toEqual(['in-grid'])
		expect(places.isGridLoadedFor({ category: 'hotel' })).toBe(true)
		expect(places.loading).toBe(false)
		expect(places.hiddenNoTravel).toBe(1)
		expect(places.mapHiddenNoTravel).toBe(5)
	})

	it('keeps a grid page that is still loading when the map loads', async () => {
		const nextPage = deferred<Page>()
		vi.mocked(listPlaces)
			.mockResolvedValueOnce({ items: summaries(PLACES_PAGE_SIZE), hiddenNoTravel: 0 })
			.mockReturnValueOnce(nextPage.promise)
			.mockResolvedValueOnce({ items: [], hiddenNoTravel: 0 })
		const places = usePlacesStore()
		await places.loadPage(true)

		const loadMore = places.loadPage(false)
		await places.loadAllForMap({})
		nextPage.resolve({ items: summaries(3, PLACES_PAGE_SIZE), hiddenNoTravel: 0 })
		await loadMore

		expect(places.items).toHaveLength(PLACES_PAGE_SIZE + 3)
	})

	it('does not count the grid as loaded for a filter whose reload failed', async () => {
		vi.mocked(listPlaces)
			.mockResolvedValueOnce({ items: summaries(2), hiddenNoTravel: 0 })
			.mockRejectedValueOnce(new Error('offline'))
		const places = usePlacesStore()
		await places.loadPage(true)

		places.setQuery({ status: 'visited' })
		await expect(places.loadPage(true)).rejects.toThrow('offline')

		expect(places.isGridLoadedFor({})).toBe(true)
		expect(places.isGridLoadedFor({ status: 'visited' })).toBe(false)
	})

	it('drops a place taken out of a collection from the lists showing it', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: summaries(2), hiddenNoTravel: 0 })
		const places = usePlacesStore()
		places.setQuery({ collection: 'c1' })
		await places.loadPage(true)
		await places.loadAllForMap({})

		places.dropFromCollection('place-1', 'c1')

		expect(places.items.map((place) => place.id)).toEqual(['place-2'])
		expect(places.mapItems).toHaveLength(2)
	})

	it('ignores a response that arrives after a newer load', async () => {
		let resolveStale: (page: Page) => void = () => {}
		vi.mocked(listPlaces)
			.mockReturnValueOnce(new Promise((resolve) => {
				resolveStale = resolve
			}))
			.mockResolvedValueOnce({ items: [aSummary({ id: 'fresh' })], hiddenNoTravel: 0 })
		const places = usePlacesStore()

		const stale = places.loadAllForMap({ tags: ['old'] })
		await places.loadAllForMap({ tags: ['new'] })
		resolveStale({ items: summaries(3), hiddenNoTravel: 0 })
		await stale

		expect(places.mapItems.map((place) => place.id)).toEqual(['fresh'])
		expect(places.isMapLoadedFor({ tags: ['new'] })).toBe(true)
	})

	it('reports the failure of the current load and drops that of a superseded one', async () => {
		vi.mocked(listPlaces).mockRejectedValueOnce(new Error('offline'))
		const places = usePlacesStore()
		await expect(places.loadAllForMap({})).rejects.toThrow('offline')

		let rejectStale: (error: Error) => void = () => {}
		vi.mocked(listPlaces)
			.mockReturnValueOnce(new Promise((_, reject) => {
				rejectStale = reject
			}))
			.mockResolvedValueOnce({ items: [], hiddenNoTravel: 0 })
		const stale = places.loadAllForMap({ tags: ['old'] })
		await places.loadAllForMap({ tags: ['new'] })
		rejectStale(new Error('aborted'))

		await expect(stale).resolves.toBeUndefined()
	})

	it('keeps the map list in sync with updates and removals', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: [aSummary({ id: 'p1' }), aSummary({ id: 'p2' })], hiddenNoTravel: 0 })
		vi.mocked(updatePlace).mockResolvedValue(aPlace({ id: 'p1', version: 2, status: 'visited' }))
		const places = usePlacesStore()
		await places.loadAllForMap({})

		await places.update('p1', { status: 'visited' }, 1)
		await places.remove('p2')

		expect(deletePlace).toHaveBeenCalledWith('p2')
		expect(places.mapItems).toHaveLength(1)
		expect(places.mapItems[0]).toMatchObject({ id: 'p1', status: 'visited', version: 2 })
	})
})
