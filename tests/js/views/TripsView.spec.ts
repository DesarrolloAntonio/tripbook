/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import TripsView from '../../../src/views/TripsView.vue'
import * as api from '../../../src/api/trips.ts'
import { RouteName } from '../../../src/routeNames.ts'
import { aTripSummary } from '../fixtures.ts'

vi.mock('@nextcloud/initial-state', () => ({
	loadState: () => ({ mapStyleUrl: 'https://tiles.example.test/style.json' }),
}))

vi.mock('../../../src/api/trips.ts', async () => {
	const actual = await vi.importActual<typeof api>('../../../src/api/trips.ts')
	return { ...actual, listTrips: vi.fn(), getTripsMap: vi.fn() }
})

const stubs = {
	NcAppContent: { template: '<div><slot /></div>' },
	NcButton: { template: '<button @click="$emit(\'click\')"><slot name="icon" /><slot /></button>', emits: ['click'] },
	NcEmptyContent: { props: ['name', 'description'], template: '<div class="empty"><h3>{{ name }}</h3><p>{{ description }}</p><slot name="action" /></div>' },
	NcTextField: { props: ['modelValue', 'label'], template: '<input :aria-label="label" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />', emits: ['update:modelValue', 'trailingButtonClick'] },
	NewTripDialog: { template: '<div class="new-trip-dialog" />' },
	TripsOverviewMap: { props: ['trips', 'entries', 'loading'], template: '<div class="trips-overview-map-stub">{{ entries.length }}</div>' },
}

async function mountView() {
	const pinia = createPinia()
	setActivePinia(pinia)
	const router = createRouter({
		history: createMemoryHistory(),
		routes: [
			{ path: '/trips', name: RouteName.Trips, component: TripsView },
			{ path: '/trip/:tripId', name: RouteName.Trip, component: { template: '<div />' } },
		],
	})
	await router.push({ name: RouteName.Trips })
	await router.isReady()
	const wrapper = mount(TripsView, { global: { plugins: [pinia, router], stubs } })
	await flushPromises()
	return wrapper
}

describe('TripsView', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('shows an empty state when the user has no trips', async () => {
		vi.mocked(api.listTrips).mockResolvedValue([])
		const wrapper = await mountView()
		expect(wrapper.text()).toContain('No trips yet')
	})

	it('renders trip cards with badges and filters them by category', async () => {
		vi.mocked(api.listTrips).mockResolvedValue([
			aTripSummary({
				id: 't1',
				name: 'Iceland',
				photoCount: 14,
				stopCount: 3,
				firstPhotoId: 'p1',
				firstTakenAt: '2026-08-12T10:00:00',
				lastTakenAt: '2026-08-16T18:00:00',
				shared: true,
			}),
			aTripSummary({
				id: 't2',
				name: 'Japan',
				photoCount: 0,
				stopCount: 2,
				startDate: '2026-10-01',
				endDate: '2026-10-10',
				shared: false,
			}),
		])

		const wrapper = await mountView()
		expect(wrapper.findAll('article.trip-card')).toHaveLength(2)
		expect(wrapper.text()).toContain('Iceland')
		expect(wrapper.text()).toContain('Japan')
		expect(wrapper.text()).toContain('3 stops · 14 photos')
		expect(wrapper.text()).toContain('2 stops')

		const plannedButton = wrapper.findAll('button.trips-view__pill').find((btn) => btn.text().includes('Planned'))
		expect(plannedButton).toBeDefined()
		await plannedButton!.trigger('click')
		expect(wrapper.findAll('article.trip-card')).toHaveLength(1)
		expect(wrapper.text()).toContain('1 of 2 trips')
		expect(wrapper.text()).toContain('Japan')
		expect(wrapper.text()).not.toContain('Iceland')

		const sharedButton = wrapper.findAll('button.trips-view__pill').find((btn) => btn.text().includes('Shared'))
		await sharedButton!.trigger('click')
		expect(wrapper.findAll('article.trip-card')).toHaveLength(1)
		expect(wrapper.text()).toContain('Iceland')
	})

	it('switches to the overview map, persists view=map in the URL, and loads mapped trips on demand', async () => {
		vi.mocked(api.listTrips).mockResolvedValue([aTripSummary({ id: 't1', name: 'Iceland', photoCount: 4 })])
		vi.mocked(api.getTripsMap).mockResolvedValue([{ tripId: 't1', points: [{ lat: 64.3, lon: -20.1, name: 'Gullfoss' }] }])

		const wrapper = await mountView()
		expect(api.getTripsMap).not.toHaveBeenCalled()

		const mapButton = wrapper.findAll('button.trips-view__mode-btn').find((btn) => btn.text().includes('Map'))
		await mapButton!.trigger('click')
		await flushPromises()

		expect(api.getTripsMap).toHaveBeenCalledTimes(1)
		expect(wrapper.find('.trips-overview-map-stub').text()).toBe('1')
		expect(wrapper.vm.$route.query.view).toBe('map')
	})
})
