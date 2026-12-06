/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import TripView from '../../../src/views/TripView.vue'
import { deleteTrip, getTrip, getTripRoute, listTrips, nameStops } from '../../../src/api/trips.ts'
import { routes } from '../../../src/router.ts'
import { aStop, aTrip, aTripPhoto } from '../fixtures.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/trips.ts')

/** Renders the page config the way the server does, for `loadState`. */
function provideConfig(heicPreviews = true): void {
	const input = Object.assign(document.createElement('input'), { type: 'hidden', id: 'initial-state-tripbook-config' })
	input.value = btoa(JSON.stringify({ mapStyleUrl: '/style.json', heicPreviews }))
	document.body.replaceChildren(input)
	// loadState() caches what it read: forget it, so that each test reads its own state.
	Reflect.deleteProperty(window, '_nc_initial_state')
}

async function mountTrip(id = 'trip-1') {
	const router = createRouter({ history: createMemoryHistory(), routes })
	await router.push(`/trip/${id}`)
	const wrapper = mount(TripView, { global: { plugins: [router], stubs: { TripMap: true, TripHeader: { props: ['trip'], emits: ['delete', 'rename'], template: '<h2 @click="$emit(\'delete\')">{{ trip.name }}</h2>' } } } })
	await flushPromises()
	return { wrapper, router }
}

describe('TripView', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		provideConfig()
		vi.resetAllMocks()
		vi.mocked(listTrips).mockResolvedValue([])
		vi.mocked(getTripRoute).mockResolvedValue({ distanceM: 0, segments: [] })
		vi.mocked(nameStops).mockResolvedValue({ stops: [], next: null })
	})

	it('shows the trip of the route with its days', async () => {
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1', name: 'Iceland' }), stops: [aStop({ id: 's1', name: 'Geysir' })], photos: [aTripPhoto({ id: 'p1', stopId: 's1' })] })

		const { wrapper } = await mountTrip()

		expect(getTrip).toHaveBeenCalledWith('trip-1')
		expect(wrapper.get('h2').text()).toBe('Iceland')
		expect(wrapper.get('h3').text()).toBe('Day 1 · Wed, Aug 12')
		expect(wrapper.findAll('.trip-photo-tile')).toHaveLength(1)
	})

	it('says so when the trip does not exist', async () => {
		vi.mocked(getTrip).mockRejectedValue(new Error('404'))

		const { wrapper } = await mountTrip()

		expect(wrapper.text()).toContain('Trip not found')
	})

	it('goes back to the places once the trip is deleted', async () => {
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1' }), stops: [], photos: [] })
		vi.mocked(deleteTrip).mockResolvedValue({ id: 'trip-1', version: 3 })
		const { wrapper, router } = await mountTrip()

		await wrapper.get('h2').trigger('click')
		await flushPromises()

		expect(deleteTrip).toHaveBeenCalledWith('trip-1')
		expect(router.currentRoute.value.path).toBe('/')
	})

	describe('when a photo has no preview', () => {
		const HINT = 'This server makes no previews of HEIC photos'

		async function tripWithFailedPreview(heicPreviews: boolean) {
			provideConfig(heicPreviews)
			vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1' }), stops: [aStop({ id: 's1', name: 'Geysir' })], photos: [aTripPhoto({ id: 'p1', stopId: 's1' })] })
			const { wrapper } = await mountTrip()
			await wrapper.find('.trip-photo-tile img').trigger('error')
			return wrapper
		}

		it('tells that the server makes no HEIC previews, the usual reason', async () => {
			const wrapper = await tripWithFailedPreview(false)

			expect(wrapper.text()).toContain(HINT)
		})

		it('points at the log on a server that previews HEIC, where the reason is another', async () => {
			const wrapper = await tripWithFailedPreview(true)

			expect(wrapper.text()).not.toContain(HINT)
			expect(wrapper.text()).toContain('Nextcloud could not make a preview of some photos')
		})
	})
})
