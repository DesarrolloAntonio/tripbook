/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '../../../src/api/http.ts'
import { createPlace, deletePlace, getPlace, listPlaces, updatePlace } from '../../../src/api/places.ts'
import { parsePlaceQuery } from '../../../src/models/placeQuery.ts'
import { reportError } from '../../../src/reportError.ts'
import { PLACES_PAGE_SIZE, usePlacesStore } from '../../../src/stores/places.ts'
import { aPlace, aSummary, summaries } from '../fixtures.ts'

vi.mock('../../../src/api/places.ts')
vi.mock('../../../src/reportError.ts')
const reloadTags = vi.hoisted(() => vi.fn())
vi.mock('../../../src/stores/stats.ts', () => ({ useStatsStore: () => ({ reload: vi.fn() }) }))
vi.mock('../../../src/stores/tags.ts', () => ({ useTagsStore: () => ({ reload: reloadTags }) }))

describe('places store', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
	})

	it.each([
		['creating', (places: ReturnType<typeof usePlacesStore>) => places.create({ name: 'New' })],
		['updating', (places: ReturnType<typeof usePlacesStore>) => places.update('p1', { tags: ['fresh'] }, 1)],
		['deleting', (places: ReturnType<typeof usePlacesStore>) => places.remove('p1')],
	])('reloads the tags after %s a place, whoever does it', async (_action, write) => {
		vi.mocked(createPlace).mockResolvedValue(aPlace({ id: 'p1' }))
		vi.mocked(updatePlace).mockResolvedValue(aPlace({ id: 'p1' }))
		vi.mocked(deletePlace).mockResolvedValue({ id: 'p1' } as never)

		await write(usePlacesStore())

		expect(reloadTags).toHaveBeenCalledOnce()
	})

	it('round-trips the query through the URL', () => {
		const urlQuery = { category: 'hotel', sort: 'travel', maxDrive: '7200' }
		const places = usePlacesStore()

		places.setQuery(parsePlaceQuery(urlQuery))

		expect(places.query).toEqual({ category: 'hotel', sort: 'travel', maxDriveSeconds: 7200 })
		expect(places.routeQuery).toEqual(urlQuery)
	})

	it('loads the first page with the query', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: summaries(3), hiddenNoTravel: 2 })
		const places = usePlacesStore()
		places.setQuery({ status: 'visited' })

		await places.loadPage(true)

		expect(listPlaces).toHaveBeenCalledWith({ status: 'visited' }, PLACES_PAGE_SIZE, 0)
		expect(places.items).toHaveLength(3)
		expect(places.hiddenNoTravel).toBe(2)
		expect(places.loaded).toBe(true)
	})

	it('appends pages and stops when a page is not full', async () => {
		vi.mocked(listPlaces)
			.mockResolvedValueOnce({ items: summaries(PLACES_PAGE_SIZE), hiddenNoTravel: 0 })
			.mockResolvedValueOnce({ items: summaries(5, PLACES_PAGE_SIZE), hiddenNoTravel: 0 })
		const places = usePlacesStore()

		await places.loadPage(true)
		await places.loadPage(false)
		await places.loadPage(false)

		expect(listPlaces).toHaveBeenCalledTimes(2)
		expect(listPlaces).toHaveBeenLastCalledWith({}, PLACES_PAGE_SIZE, PLACES_PAGE_SIZE)
		expect(places.items).toHaveLength(PLACES_PAGE_SIZE + 5)
		expect(places.hasMore).toBe(false)
	})

	it('reads the listed places again with the next page after an edit, as the edited one may have left the filter', async () => {
		const first = summaries(PLACES_PAGE_SIZE)
		const edited = first[0]!
		// The server lists the edited place no more: every later place moved up by one.
		const afterEdit = [...first.slice(1), ...summaries(5, PLACES_PAGE_SIZE)]
		vi.mocked(listPlaces)
			.mockResolvedValueOnce({ items: first, hiddenNoTravel: 0 })
			.mockResolvedValueOnce({ items: afterEdit, hiddenNoTravel: 0 })
		vi.mocked(updatePlace).mockResolvedValue(aPlace({ id: edited.id, version: 2, status: 'visited' }))
		const places = usePlacesStore()
		await places.loadPage(true)

		await places.update(edited.id, { status: 'visited' }, 1)
		await places.loadPage(false)

		expect(listPlaces).toHaveBeenLastCalledWith({}, 2 * PLACES_PAGE_SIZE, 0)
		expect(places.items.map((item) => item.id)).toEqual(afterEdit.map((item) => item.id))
		expect(places.hasMore).toBe(false)
	})

	it('replaces the items when reset', async () => {
		vi.mocked(listPlaces)
			.mockResolvedValueOnce({ items: summaries(2), hiddenNoTravel: 0 })
			.mockResolvedValueOnce({ items: [aSummary({ id: 'other' })], hiddenNoTravel: 0 })
		const places = usePlacesStore()

		await places.loadPage(true)
		await places.loadPage(true)

		expect(places.items.map((place) => place.id)).toEqual(['other'])
	})

	it('ignores a page that arrives after a newer reset', async () => {
		let resolveStale: (page: { items: ReturnType<typeof summaries>, hiddenNoTravel: number }) => void = () => {}
		vi.mocked(listPlaces)
			.mockReturnValueOnce(new Promise((resolve) => {
				resolveStale = resolve
			}))
			.mockResolvedValueOnce({ items: [aSummary({ id: 'fresh' })], hiddenNoTravel: 0 })
		const places = usePlacesStore()

		const stale = places.loadPage(true)
		await places.loadPage(true)
		resolveStale({ items: summaries(3), hiddenNoTravel: 0 })
		await stale

		expect(places.items.map((place) => place.id)).toEqual(['fresh'])
	})

	it('drops the failure of a request superseded by a newer reset', async () => {
		let rejectStale: (error: Error) => void = () => {}
		vi.mocked(listPlaces)
			.mockReturnValueOnce(new Promise((_, reject) => {
				rejectStale = reject
			}))
			.mockResolvedValueOnce({ items: [aSummary({ id: 'fresh' })], hiddenNoTravel: 0 })
		const places = usePlacesStore()

		const stale = places.loadPage(true)
		await places.loadPage(true)
		rejectStale(new Error('aborted'))

		await expect(stale).resolves.toBeUndefined()
		expect(places.items.map((place) => place.id)).toEqual(['fresh'])
	})

	it('reports the failure of the current request', async () => {
		vi.mocked(listPlaces).mockRejectedValue(new Error('offline'))
		const places = usePlacesStore()

		await expect(places.loadPage(true)).rejects.toThrow('offline')
		expect(places.loading).toBe(false)
	})

	it('caches a fetched place by id', async () => {
		vi.mocked(getPlace).mockResolvedValue(aPlace({ id: 'p1' }))
		const places = usePlacesStore()

		await places.fetchOne('p1')

		expect(places.byId.p1).toEqual(aPlace({ id: 'p1' }))
	})

	it('updates the cache and the listed summary after an update', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: [aSummary({ id: 'p1', travel: { durationS: 60, distanceM: 900, status: 'ok' } })], hiddenNoTravel: 0 })
		vi.mocked(updatePlace).mockResolvedValue(aPlace({ id: 'p1', version: 2, status: 'visited' }))
		const places = usePlacesStore()
		await places.loadPage(true)

		await places.update('p1', { status: 'visited' }, 1)

		expect(updatePlace).toHaveBeenCalledWith('p1', { status: 'visited' }, 1)
		expect(places.byId.p1?.status).toBe('visited')
		expect(places.items[0]).toMatchObject({ status: 'visited', version: 2, travel: { durationS: 60 } })
	})

	it('refreshes the cached place and the listed summary from the server', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: [aSummary({ version: 3 })], hiddenNoTravel: 0 })
		vi.mocked(getPlace).mockResolvedValue(aPlace({ version: 5, coverPhotoId: 'photo-1' }))
		const places = usePlacesStore()
		await places.loadPage(true)

		await places.refresh('place-1')

		expect(places.byId['place-1']?.version).toBe(5)
		expect(places.items[0]?.coverPhotoId).toBe('photo-1')
	})

	it('marks the drive time as pending when the coordinates moved', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: [aSummary({ id: 'p1', travel: { durationS: 60, distanceM: 900, status: 'ok' } })], hiddenNoTravel: 0 })
		vi.mocked(updatePlace).mockResolvedValue(aPlace({ id: 'p1', version: 2, latitude: 40.4168, longitude: -3.7038 }))
		const places = usePlacesStore()
		await places.loadPage(true)

		await places.update('p1', { latitude: 40.4168, longitude: -3.7038 }, 1)

		expect(places.items[0]?.travel).toEqual({ durationS: null, distanceM: null, status: 'pending' })
	})

	it('shows no drive time once the coordinates are cleared', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: [aSummary({ id: 'p1', travel: { durationS: 60, distanceM: 900, status: 'ok' } })], hiddenNoTravel: 0 })
		vi.mocked(updatePlace).mockResolvedValue(aPlace({ id: 'p1', version: 2, latitude: null, longitude: null }))
		const places = usePlacesStore()
		await places.loadPage(true)

		await places.update('p1', { latitude: null, longitude: null }, 1)

		expect(places.items[0]?.travel).toBeNull()
	})

	it('takes the server place when an update is out of date, and rethrows', async () => {
		const conflict = new ApiError(412, undefined, aPlace({ id: 'p1', version: 5, name: 'Renamed elsewhere' }))
		vi.mocked(listPlaces).mockResolvedValue({ items: [aSummary({ id: 'p1' })], hiddenNoTravel: 0 })
		vi.mocked(updatePlace).mockRejectedValue(conflict)
		const places = usePlacesStore()
		await places.loadPage(true)

		await expect(places.update('p1', { status: 'visited' }, 1)).rejects.toBe(conflict)

		expect(places.byId.p1).toMatchObject({ version: 5, name: 'Renamed elsewhere' })
		expect(places.items[0]).toMatchObject({ version: 5, name: 'Renamed elsewhere' })
	})

	it('finds the listed summary of a place', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: summaries(2), hiddenNoTravel: 0 })
		const places = usePlacesStore()
		await places.loadPage(true)

		expect(places.summaryOf('place-2')?.id).toBe('place-2')
		expect(places.summaryOf('unlisted')).toBeUndefined()
	})

	it('forgets a removed place', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: summaries(2), hiddenNoTravel: 0 })
		vi.mocked(deletePlace).mockResolvedValue({ id: 'place-1', version: 3 })
		const places = usePlacesStore()
		await places.loadPage(true)

		await places.remove('place-1')

		expect(places.items.map((place) => place.id)).toEqual(['place-2'])
		expect(places.byId['place-1']).toBeUndefined()
	})

	it('lists the grid again from the first page, e.g. after a new place', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: summaries(1), hiddenNoTravel: 0 })
		const places = usePlacesStore()
		places.setQuery({ status: 'planned' })
		await places.loadPage(true)
		vi.mocked(listPlaces).mockResolvedValue({ items: summaries(2), hiddenNoTravel: 0 })

		await places.relist()

		expect(listPlaces).toHaveBeenLastCalledWith({ status: 'planned' }, PLACES_PAGE_SIZE, 0)
		expect(places.items).toHaveLength(2)
	})

	it('lists the map again with the filter it was loaded for', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: summaries(1), hiddenNoTravel: 0 })
		const places = usePlacesStore()
		await places.loadAllForMap({ category: 'hotel' })
		vi.mocked(listPlaces).mockResolvedValue({ items: summaries(2), hiddenNoTravel: 0 })

		await places.relist()

		expect(listPlaces).toHaveBeenLastCalledWith({ category: 'hotel' }, expect.any(Number), 0)
		expect(places.mapItems).toHaveLength(2)
	})

	it('lists the grid and the map again when both were loaded, whichever is shown', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: summaries(1), hiddenNoTravel: 0 })
		const places = usePlacesStore()
		await places.loadPage(true)
		await places.loadAllForMap({})
		vi.mocked(listPlaces).mockResolvedValue({ items: summaries(2), hiddenNoTravel: 0 })

		await places.relist()

		expect(places.items).toHaveLength(2)
		expect(places.mapItems).toHaveLength(2)
	})

	it('does not list what was never loaded', async () => {
		await usePlacesStore().relist()

		expect(listPlaces).not.toHaveBeenCalled()
	})

	it('tells, and does not throw, when the places cannot be read again after the server changed them', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: summaries(1), hiddenNoTravel: 0 })
		const places = usePlacesStore()
		await places.loadPage(true)
		const offline = new Error('offline')
		vi.mocked(listPlaces).mockRejectedValue(offline)

		await places.reloadAfterTagRewrite('spa')

		expect(reportError).toHaveBeenCalledExactlyOnceWith('Could not load the places', offline)
	})

	it('reads the lists and the cached places of a deleted category again', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: [aSummary({ id: 'p1', category: 'k1' })], hiddenNoTravel: 0 })
		vi.mocked(getPlace).mockImplementation(async (id) => aPlace({ id, category: id === 'p1' ? 'k1' : 'hotel' }))
		const places = usePlacesStore()
		await places.loadPage(true)
		await places.fetchOne('p1')
		await places.fetchOne('p2')
		vi.mocked(listPlaces).mockResolvedValue({ items: [aSummary({ id: 'p1', category: 'general' })], hiddenNoTravel: 0 })
		vi.mocked(getPlace).mockResolvedValue(aPlace({ id: 'p1', category: 'general', version: 9 }))
		vi.mocked(getPlace).mockClear()

		await places.reloadAfterCategoryRemoved('k1')

		expect(places.items.map((item) => item.category)).toEqual(['general'])
		expect(getPlace).toHaveBeenCalledExactlyOnceWith('p1')
		expect(places.byId.p1).toMatchObject({ category: 'general', version: 9 })
	})
})
