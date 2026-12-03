/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import TripView from '../../../src/views/TripView.vue'
import { deleteTrip, getTrip, listTrips } from '../../../src/api/trips.ts'
import { routes } from '../../../src/router.ts'
import { aTrip, aTripPhoto } from '../fixtures.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/trips.ts')

/** Renders the page config the way the server does, for `loadState`. */
function provideConfig(): void {
	const input = Object.assign(document.createElement('input'), { type: 'hidden', id: 'initial-state-tripbook-config' })
	input.value = btoa(JSON.stringify({ mapStyleUrl: '/style.json' }))
	document.body.replaceChildren(input)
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
	})

	it('shows the trip of the route with its days', async () => {
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1', name: 'Iceland' }), photos: [aTripPhoto({ id: 'p1' })] })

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
		vi.mocked(getTrip).mockResolvedValue({ ...aTrip({ id: 'trip-1' }), photos: [] })
		vi.mocked(deleteTrip).mockResolvedValue({ id: 'trip-1', version: 3 })
		const { wrapper, router } = await mountTrip()

		await wrapper.get('h2').trigger('click')
		await flushPromises()

		expect(deleteTrip).toHaveBeenCalledWith('trip-1')
		expect(router.currentRoute.value.path).toBe('/')
	})
})
