/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { StopOrigin } from '../../../src/composables/useStopOrigin.ts'

import { showError } from '@nextcloud/dialogs'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { addTripPhoto } from '../../../src/api/photos.ts'
import { confirmStopPlace, getTrip, getTripPlaces, getTripRoute, nameStops } from '../../../src/api/trips.ts'
import { useStopOrigin } from '../../../src/composables/useStopOrigin.ts'
import { routes } from '../../../src/router.ts'
import { useTripsStore } from '../../../src/stores/trips.ts'
import { aPlace, aStop, aTrip, aTripPhoto } from '../fixtures.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/trips.ts')
vi.mock('../../../src/api/photos.ts')
vi.mock('../../../src/api/places.ts')
vi.mock('../../../src/api/stats.ts')
vi.mock('../../../src/api/tags.ts')

const stop = aStop({ id: 's1', tripId: 't1', name: 'Geysir' })

/** The origin as a form opened at `path` gets it. */
async function originAt(path: string) {
	const router = createRouter({ history: createMemoryHistory(), routes })
	await router.push(path)
	let origin: StopOrigin | null = null
	mount(defineComponent({
		setup() {
			origin = useStopOrigin()
			return () => null
		},
	}), { global: { plugins: [router] } })
	return { origin: origin as StopOrigin | null, router }
}

describe('useStopOrigin', () => {
	beforeEach(async () => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		vi.mocked(getTripRoute).mockResolvedValue({ distanceM: 0, segments: [], legs: [] })
		vi.mocked(nameStops).mockResolvedValue({ stops: [], next: null })
		vi.mocked(getTripPlaces).mockResolvedValue({ places: [], suggestions: [] })
		vi.mocked(getTrip).mockResolvedValue({
			...aTrip({ id: 't1' }),
			stops: [stop],
			photos: [aTripPhoto({ id: 'late', stopId: 's1', takenAt: '2026-08-12T11:00:00' }), aTripPhoto({ id: 'first', stopId: 's1', takenAt: '2026-08-12T10:00:00' })],
		})
		await useTripsStore().open('t1')
	})

	it('is none for a form that was not opened from a stop of the open trip', async () => {
		expect((await originAt('/place/new')).origin).toBeNull()
		expect((await originAt('/place/new?stop=other')).origin).toBeNull()
	})

	it('starts the place with what the stop tells', async () => {
		expect((await originAt('/place/new?stop=s1')).origin?.draft).toEqual({ name: 'Geysir', status: 'visited' })
	})

	it('gives the saved place the first photo of the stop, links them and goes back to the trip', async () => {
		vi.mocked(confirmStopPlace).mockResolvedValue({ stop: { ...stop, placeId: 'p1', match: 'confirmed' }, place: aPlace({ id: 'p1' }) })
		const { origin, router } = await originAt('/place/new?stop=s1')

		await origin?.placeSaved('p1')

		expect(addTripPhoto).toHaveBeenCalledWith('p1', 'first')
		expect(confirmStopPlace).toHaveBeenCalledWith('s1', 'p1')
		expect(router.currentRoute.value.fullPath).toBe('/trip/t1')
	})

	it('links the stop also when its photo cannot be added, and tells', async () => {
		vi.mocked(addTripPhoto).mockRejectedValue(new Error('gone'))
		vi.mocked(confirmStopPlace).mockResolvedValue({ stop: { ...stop, placeId: 'p1', match: 'confirmed' }, place: aPlace({ id: 'p1' }) })
		const { origin } = await originAt('/place/new?stop=s1')

		await origin?.placeSaved('p1')
		await flushPromises()

		expect(showError).toHaveBeenCalledWith('Could not add the photo of the stop to the place')
		expect(confirmStopPlace).toHaveBeenCalledWith('s1', 'p1')
	})

	it('goes back to the trip when the form is left', async () => {
		const { origin, router } = await originAt('/place/new?stop=s1')

		await origin?.leave()

		expect(router.currentRoute.value.fullPath).toBe('/trip/t1')
	})
})
