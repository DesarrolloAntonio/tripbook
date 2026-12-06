/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createTrip, deleteTrip, getTrip, importPhotos, listTrips, updateTrip } from '../../../src/api/trips.ts'
import { useTripsStore } from '../../../src/stores/trips.ts'
import { aTrip, aTripPhoto, aTripSummary } from '../fixtures.ts'

vi.mock('../../../src/api/trips.ts')

describe('trips store', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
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
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 't1' }), photos: [photo] })
		const trips = useTripsStore()

		await trips.open('t1')

		expect(trips.current?.id).toBe('t1')
		expect(trips.current?.photos).toEqual([photo])
	})

	it('forgets a removed trip, also when it is the open one', async () => {
		vi.mocked(listTrips).mockResolvedValue([aTripSummary({ id: 't1' })])
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 't1' }), photos: [] })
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
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 't1', name: 'Iceland', version: 4 }), photos: [aTripPhoto()] })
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
})
