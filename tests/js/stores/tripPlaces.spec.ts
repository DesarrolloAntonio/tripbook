/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripDetails, TripPlaces } from '../../../src/api/types.ts'

import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { confirmStopPlace, forgetStopPlace, getTrip, getTripPlaces, getTripRoute, nameStops, rejectStopPlace } from '../../../src/api/trips.ts'
import { usePlacesStore } from '../../../src/stores/places.ts'
import { useTripPlacesStore } from '../../../src/stores/tripPlaces.ts'
import { useTripsStore } from '../../../src/stores/trips.ts'
import { aPlace, aStop, aTrip } from '../fixtures.ts'

vi.mock('../../../src/api/trips.ts')
vi.mock('../../../src/api/places.ts')
vi.mock('../../../src/api/stats.ts')
vi.mock('../../../src/api/tags.ts')

const geysir = aPlace({ id: 'geysir', name: 'Geysir' })
const SUGGESTED: TripPlaces = { places: [geysir], suggestions: [{ stopId: 's1', placeId: 'geysir' }] }
const stop = aStop({ id: 's1', tripId: 't1', name: 'Geysir', version: 3 })

function details(overrides: Partial<TripDetails> = {}): TripDetails {
	return { ...aTrip({ id: 't1', version: 4 }), stops: [stop], photos: [], ...overrides }
}

async function openTrip(trip = details()): Promise<ReturnType<typeof useTripPlacesStore>> {
	vi.mocked(getTrip).mockResolvedValue(trip)
	const tripPlaces = useTripPlacesStore()
	await useTripsStore().open(trip.id)
	await flushPromises()
	return tripPlaces
}

describe('trip places store', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		vi.mocked(getTripRoute).mockResolvedValue({ distanceM: 0, segments: [], legs: [] })
		vi.mocked(nameStops).mockResolvedValue({ stops: [], next: null })
		vi.mocked(getTripPlaces).mockResolvedValue(SUGGESTED)
	})

	it('has no places while no trip is open, and asks for those of the trip that opens', async () => {
		const tripPlaces = useTripPlacesStore()
		await flushPromises()
		expect(tripPlaces.places).toBeNull()
		expect(getTripPlaces).not.toHaveBeenCalled()

		await openTrip()

		expect(getTripPlaces).toHaveBeenCalledExactlyOnceWith('t1')
		expect(tripPlaces.places).toEqual(SUGGESTED)
	})

	it('shows no place when the server cannot tell them', async () => {
		vi.mocked(getTripPlaces).mockRejectedValue(new Error('offline'))

		expect((await openTrip()).places).toBeNull()
	})

	it('forgets the places of a trip when another one opens', async () => {
		const tripPlaces = await openTrip()
		const answer = Promise.withResolvers<TripPlaces>()
		vi.mocked(getTripPlaces).mockReturnValue(answer.promise)
		vi.mocked(getTrip).mockResolvedValue(details({ id: 't2' }))

		await useTripsStore().open('t2')
		await flushPromises()

		expect(tripPlaces.places).toBeNull()
	})

	it('confirms the place of a stop: the stop and the place are shown as they are now, and the places asked for again', async () => {
		const tripPlaces = await openTrip()
		const visited = { ...geysir, status: 'visited' as const, version: 8 }
		vi.mocked(confirmStopPlace).mockResolvedValue({ stop: { ...stop, placeId: 'geysir', match: 'confirmed', version: 9 }, place: visited })
		const confirmed: TripPlaces = { places: [visited], suggestions: [] }
		vi.mocked(getTripPlaces).mockResolvedValue(confirmed)
		const replace = vi.spyOn(usePlacesStore(), 'replace')

		await tripPlaces.confirm('s1', 'geysir')
		await flushPromises()

		expect(confirmStopPlace).toHaveBeenCalledWith('s1', 'geysir')
		expect(useTripsStore().current).toMatchObject({ version: 9, stops: [{ match: 'confirmed', placeId: 'geysir' }] })
		expect(replace).toHaveBeenCalledWith(visited)
		expect(tripPlaces.places).toEqual(confirmed)
	})

	it('rejects the place of a stop and takes the decision back, each based on the version of the stop', async () => {
		const tripPlaces = await openTrip()
		const rejected = { ...stop, placeId: 'geysir', match: 'rejected' as const, version: 9 }
		vi.mocked(rejectStopPlace).mockResolvedValue(rejected)
		vi.mocked(forgetStopPlace).mockResolvedValue({ ...stop, version: 10 })

		await tripPlaces.reject(stop, 'geysir')
		expect(rejectStopPlace).toHaveBeenCalledWith('s1', 'geysir', 3)
		expect(useTripsStore().current?.stops[0]?.match).toBe('rejected')

		await tripPlaces.undecide(rejected)
		expect(forgetStopPlace).toHaveBeenCalledWith('s1', 9)
		expect(useTripsStore().current?.stops[0]?.match).toBeNull()
		await flushPromises()
		expect(getTripPlaces).toHaveBeenCalledTimes(3)
	})
})
