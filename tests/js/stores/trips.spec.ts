/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripDetails, TripRoute } from '../../../src/api/types.ts'

import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '../../../src/api/http.ts'
import { createStop, createTrip, deleteStop, deleteTrip, getTrip, getTripRoute, groupStops, importPhotos, listTrips, mergeStops, movePhoto, nameStops, renameStop, setPhotoHidden, splitStop, updateStopNote, updateTrip } from '../../../src/api/trips.ts'
import { useTripsStore } from '../../../src/stores/trips.ts'
import { aStop, aTrip, aTripPhoto, aTripSummary } from '../fixtures.ts'

vi.mock('../../../src/api/trips.ts')

const ROUTE = { distanceM: 1200, segments: [] }

function details(overrides: Partial<TripDetails> = {}): TripDetails {
	return { ...aTrip({ id: 't1', version: 4 }), stops: [aStop({ id: 's1', tripId: 't1', name: 'Geysir' })], photos: [aTripPhoto({ id: 'p1', tripId: 't1', stopId: 's1' })], ...overrides }
}

describe('trips store', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		vi.mocked(getTripRoute).mockResolvedValue(ROUTE)
		vi.mocked(nameStops).mockResolvedValue({ stops: [], next: null })
	})

	it('loads the trips', async () => {
		vi.mocked(listTrips).mockResolvedValue([aTripSummary({ id: 't1' }), aTripSummary({ id: 't2' })])
		const trips = useTripsStore()

		await trips.load()

		expect(trips.items.map((trip) => trip.id)).toEqual(['t1', 't2'])
	})

	it('creates a trip, adds the photos of its source and lists it first', async () => {
		vi.mocked(listTrips).mockResolvedValue([aTripSummary({ id: 'old' })])
		vi.mocked(createTrip).mockResolvedValue(aTrip({ id: 'new', name: 'Iceland' }))
		vi.mocked(importPhotos).mockResolvedValue({ added: 2, restored: 0, skipped: 1, trip: aTrip({ id: 'new', version: 3 }) })
		const trips = useTripsStore()
		await trips.load()
		vi.mocked(listTrips).mockResolvedValue([aTripSummary({ id: 'new', photoCount: 2 }), aTripSummary({ id: 'old' })])

		const result = await trips.create('Iceland', { fileIds: [7, 8], album: 'Iceland 2026' })

		expect(createTrip).toHaveBeenCalledWith({ name: 'Iceland' })
		expect(importPhotos).toHaveBeenCalledWith('new', { fileIds: [7, 8], album: 'Iceland 2026' })
		expect(result).toEqual({ id: 'new', added: 2, skipped: 1 })
		expect(trips.items.map((trip) => trip.id)).toEqual(['new', 'old'])
	})

	it('does not leave an empty trip behind when its photos cannot be added', async () => {
		const failure = new Error('too many files')
		vi.mocked(createTrip).mockResolvedValue(aTrip({ id: 'new' }))
		vi.mocked(importPhotos).mockRejectedValue(failure)
		vi.mocked(deleteTrip).mockResolvedValue({ id: 'new', version: 2 })
		const trips = useTripsStore()

		await expect(trips.create('Iceland', { folderId: 7 })).rejects.toBe(failure)

		expect(deleteTrip).toHaveBeenCalledWith('new')
	})

	it('opens a trip with its photos', async () => {
		const photo = aTripPhoto({ tripId: 't1' })
		vi.mocked(getTrip).mockResolvedValue(details({ photos: [photo] }))
		const trips = useTripsStore()

		await trips.open('t1')

		expect(trips.current?.id).toBe('t1')
		expect(trips.current?.photos).toEqual([photo])
	})

	it('forgets a removed trip, also when it is the open one', async () => {
		vi.mocked(listTrips).mockResolvedValue([aTripSummary({ id: 't1' })])
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 't1' }), stops: [], photos: [] })
		vi.mocked(deleteTrip).mockResolvedValue({ id: 't1', version: 5 })
		const trips = useTripsStore()
		await trips.load()
		await trips.open('t1')

		await trips.remove('t1')

		expect(deleteTrip).toHaveBeenCalledWith('t1')
		expect(trips.items).toEqual([])
		expect(trips.current).toBeNull()
	})

	it('renames a trip in the list and on screen', async () => {
		vi.mocked(listTrips).mockResolvedValue([aTripSummary({ id: 't1', name: 'Iceland', photoCount: 3 })])
		vi.mocked(getTrip).mockResolvedValue(details({ name: 'Iceland' }))
		vi.mocked(updateTrip).mockResolvedValue(aTrip({ id: 't1', name: 'Iceland 2026', version: 5 }))
		const trips = useTripsStore()
		await trips.load()
		await trips.open('t1')

		await trips.rename('t1', 'Iceland 2026')

		expect(updateTrip).toHaveBeenCalledWith('t1', { name: 'Iceland 2026' }, 4)
		expect(trips.items[0]).toMatchObject({ name: 'Iceland 2026', photoCount: 3 })
		expect(trips.current).toMatchObject({ name: 'Iceland 2026', version: 5 })
		expect(trips.current?.photos).toHaveLength(1)
	})

	it('asks for the route of the trip it opens, and has none until it comes', async () => {
		vi.mocked(getTrip).mockResolvedValue(details())
		const answer = Promise.withResolvers<TripRoute>()
		vi.mocked(getTripRoute).mockReturnValue(answer.promise)
		const trips = useTripsStore()

		await trips.open('t1')

		expect(getTripRoute).toHaveBeenCalledWith('t1')
		expect(trips.route).toBeNull()
		answer.resolve(ROUTE)
		await flushPromises()
		expect(trips.route).toEqual(ROUTE)
	})

	it('stays without a route when the server cannot give one', async () => {
		vi.mocked(getTrip).mockResolvedValue(details())
		vi.mocked(getTripRoute).mockRejectedValue(new Error('down'))
		const trips = useTripsStore()

		await trips.open('t1')
		await flushPromises()

		expect(trips.route).toBeNull()
	})

	it('loads and caches a day route, and clears it when stops change', async () => {
		const dayRoute: TripRoute = { distanceM: 5000, segments: [{ kind: 'road', coordinates: [[10, 47], [11, 47.2]] }] }
		vi.mocked(getTrip).mockResolvedValue(details())
		vi.mocked(getTripRoute).mockImplementation(async (_id, day) => day === '2026-08-12' ? dayRoute : ROUTE)
		vi.mocked(mergeStops).mockResolvedValue(details({ version: 5 }))
		const trips = useTripsStore()

		await trips.open('t1')
		await flushPromises()

		await trips.loadDayRoute('2026-08-12')
		await trips.loadDayRoute('2026-08-12')
		expect(getTripRoute).toHaveBeenCalledWith('t1', '2026-08-12')
		expect(vi.mocked(getTripRoute).mock.calls.filter((call) => call[1] === '2026-08-12')).toHaveLength(1)
		expect(trips.dayRoutes['2026-08-12']).toEqual(dayRoute)

		await trips.mergeStops('s1', 's0')
		expect(trips.dayRoutes).toEqual({})
	})

	it('updates cover, trip notes, day notes, stop notes, hidden photos and manual stops', async () => {
		const trip = details({ version: 4, coverPhotoId: 'p1' })
		vi.mocked(getTrip).mockResolvedValue(trip)
		vi.mocked(updateTrip).mockImplementation(async (_id, fields) => ({ ...aTrip({ id: 't1', version: 5 }), ...fields }))
		vi.mocked(updateStopNote).mockResolvedValue(aStop({ id: 's1', tripId: 't1', note: 'Great view', version: 6 }))
		vi.mocked(setPhotoHidden).mockResolvedValue(aTripPhoto({ id: 'p1', tripId: 't1', hidden: true, version: 7 }))
		vi.mocked(createStop).mockResolvedValue({ stop: aStop({ id: 's2', tripId: 't1', name: 'Salzburg', version: 8 }), place: null })
		vi.mocked(deleteStop).mockResolvedValue({ id: 's2', version: 9 })
		const trips = useTripsStore()
		await trips.open('t1')

		await trips.setCover('p1')
		expect(updateTrip).toHaveBeenCalledWith('t1', { coverPhotoId: 'p1' }, 4)

		await trips.setNotes('Sunny trip')
		expect(updateTrip).toHaveBeenCalledWith('t1', { notes: 'Sunny trip' }, 5)

		await trips.setDayNote('2026-08-12', 'Day one')
		expect(updateTrip).toHaveBeenCalledWith('t1', { dayNotes: { '2026-08-12': 'Day one' } }, 5)

		await trips.setStopNote('s1', 'Great view')
		expect(trips.current?.stops[0]?.note).toBe('Great view')

		await trips.setPhotoHidden('p1', true)
		expect(trips.current?.photos[0]?.hidden).toBe(true)
		expect(trips.current?.coverPhotoId).toBeNull()

		await trips.addStop({ name: 'Salzburg' })
		expect(trips.current?.stops).toHaveLength(2)

		await trips.removeStop('s2')
		expect(trips.current?.stops).toHaveLength(1)
	})

	it('has the photos of a trip made before stops existed put into stops', async () => {
		const ungrouped = details({ stops: [] })
		vi.mocked(getTrip).mockResolvedValue(ungrouped)
		vi.mocked(groupStops).mockResolvedValue(details())
		const trips = useTripsStore()

		await trips.open('t1')

		expect(groupStops).toHaveBeenCalledWith('t1')
		expect(trips.current?.stops).toHaveLength(1)

		vi.mocked(groupStops).mockRejectedValue(new Error('down'))
		await trips.open('t1')
		expect(trips.current).toEqual(ungrouped)
	})

	it('has the unnamed stops named in turns until none is left', async () => {
		const unnamed = [aStop({ id: 's1', tripId: 't1' }), aStop({ id: 's2', tripId: 't1' })]
		vi.mocked(getTrip).mockResolvedValue(details({ stops: unnamed }))
		vi.mocked(nameStops)
			.mockResolvedValueOnce({ stops: [aStop({ id: 's1', tripId: 't1', name: 'Geysir', version: 7 })], next: 's1' })
			.mockResolvedValueOnce({ stops: [aStop({ id: 's2', tripId: 't1', name: 'Gullfoss', version: 8 })], next: null })
		const trips = useTripsStore()

		await trips.open('t1')
		await flushPromises()

		expect(vi.mocked(nameStops).mock.calls).toEqual([['t1', undefined], ['t1', 's1']])
		expect(trips.current?.stops.map((stop) => stop.name)).toEqual(['Geysir', 'Gullfoss'])
		expect(trips.current?.version).toBe(8)
	})

	it('asks nobody for names when every stop has one, and gives up when the server cannot name', async () => {
		vi.mocked(getTrip).mockResolvedValue(details())
		const trips = useTripsStore()
		await trips.open('t1')
		await flushPromises()
		expect(nameStops).not.toHaveBeenCalled()

		vi.mocked(getTrip).mockResolvedValue(details({ stops: [aStop({ id: 's1', tripId: 't1' })] }))
		vi.mocked(nameStops).mockRejectedValue(new Error('down'))
		await trips.open('t1')
		await flushPromises()

		expect(nameStops).toHaveBeenCalledTimes(1)
		expect(trips.current?.stops[0]?.name).toBeNull()
	})

	it('renames a stop, and the trip takes its version', async () => {
		vi.mocked(getTrip).mockResolvedValue(details())
		vi.mocked(renameStop).mockResolvedValue(aStop({ id: 's1', tripId: 't1', name: 'Strokkur', version: 9 }))
		const trips = useTripsStore()
		await trips.open('t1')

		await trips.renameStop('s1', 'Strokkur')

		expect(renameStop).toHaveBeenCalledWith('s1', 'Strokkur', 1)
		expect(trips.current).toMatchObject({ version: 9, stops: [{ name: 'Strokkur' }] })
	})

	it('renames over a name the server gave the stop meanwhile', async () => {
		vi.mocked(getTrip).mockResolvedValue(details())
		const named = aStop({ id: 's1', tripId: 't1', name: 'Haukadalur', version: 6 })
		vi.mocked(renameStop)
			.mockRejectedValueOnce(new ApiError(412, 'conflict', named))
			.mockResolvedValueOnce(aStop({ id: 's1', tripId: 't1', name: 'Strokkur', version: 9 }))
		const trips = useTripsStore()
		await trips.open('t1')

		await trips.renameStop('s1', 'Strokkur')

		expect(renameStop).toHaveBeenLastCalledWith('s1', 'Strokkur', 6)
		expect(trips.current?.stops[0]?.name).toBe('Strokkur')
	})

	it('shows the trip the server answers after merging or splitting stops, and asks for its route again', async () => {
		vi.mocked(getTrip).mockResolvedValue(details())
		const merged = details({ version: 10, stops: [] })
		const split = details({ version: 11 })
		vi.mocked(mergeStops).mockResolvedValue(merged)
		vi.mocked(splitStop).mockResolvedValue(split)
		const trips = useTripsStore()
		await trips.open('t1')

		await trips.mergeStops('s1', 's0')
		expect(mergeStops).toHaveBeenCalledWith('s1', 's0')
		expect(trips.current).toEqual(merged)

		await trips.splitStop('s1', 'p1')
		expect(splitStop).toHaveBeenCalledWith('s1', 'p1')
		expect(trips.current).toEqual(split)
		expect(getTripRoute).toHaveBeenCalledTimes(3)
	})

	it('moves a photo to another stop and asks for the route again', async () => {
		vi.mocked(getTrip).mockResolvedValue(details())
		vi.mocked(movePhoto).mockResolvedValue(aTripPhoto({ id: 'p1', tripId: 't1', stopId: 's2', version: 12 }))
		const trips = useTripsStore()
		await trips.open('t1')
		await flushPromises()
		const answer = Promise.withResolvers<TripRoute>()
		vi.mocked(getTripRoute).mockReturnValue(answer.promise)

		await trips.movePhoto('p1', 's2')

		expect(movePhoto).toHaveBeenCalledWith('p1', 's2', 1)
		expect(trips.current).toMatchObject({ version: 12, photos: [{ stopId: 's2' }] })
		expect(trips.route).toBeNull()
		answer.resolve(ROUTE)
		await flushPromises()
		expect(trips.route).toEqual(ROUTE)
	})
})
