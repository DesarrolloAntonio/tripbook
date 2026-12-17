/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripRoute, TripsStats, TripStatItem } from '../../../src/api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import TripsView from '../../../src/views/TripsView.vue'
import * as api from '../../../src/api/trips.ts'
import { reportError } from '../../../src/reportError.ts'
import { RouteName } from '../../../src/routeNames.ts'
import { aTripSummary } from '../fixtures.ts'

vi.mock('@nextcloud/initial-state', () => ({
	loadState: () => ({ mapStyleUrl: 'https://tiles.example.test/style.json' }),
}))

vi.mock('../../../src/reportError.ts', () => ({
	reportError: vi.fn(),
}))

vi.mock('../../../src/api/trips.ts', async () => {
	const actual = await vi.importActual<typeof api>('../../../src/api/trips.ts')
	return { ...actual, listTrips: vi.fn(), getTripsMap: vi.fn(), getTripsStats: vi.fn(), getTripRoute: vi.fn() }
})

const stubs = {
	NcAppContent: { template: '<div><slot /></div>' },
	NcButton: { template: '<button @click="$emit(\'click\')"><slot name="icon" /><slot /></button>', emits: ['click'] },
	NcEmptyContent: { props: ['name', 'description'], template: '<div class="empty"><h3>{{ name }}</h3><p>{{ description }}</p><slot name="action" /></div>' },
	NcTextField: { props: ['modelValue', 'label'], template: '<input :aria-label="label" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />', emits: ['update:modelValue', 'trailingButtonClick'] },
	NewTripDialog: { template: '<div class="new-trip-dialog" />' },
	TripsOverviewMap: { props: ['trips', 'entries', 'loading'], template: '<div class="trips-overview-map-stub">{{ entries.length }}</div>' },
}

function aStatItem(overrides: Partial<TripStatItem> = {}): TripStatItem {
	return {
		id: 't1',
		name: 'Fjord Loop',
		startDate: '2025-07-01',
		endDate: '2025-07-03',
		year: 2025,
		month: 7,
		days: 3,
		dates: ['2025-07-01', '2025-07-02', '2025-07-03'],
		daysByMonth: { '2025-07': 3 },
		distanceM: 100_000,
		distanceEstimated: false,
		stops: 4,
		photos: 20,
		planned: false,
		shared: false,
		coverPhotoId: null,
		firstPhotoId: 'p1',
		linkedPlaceIds: [],
		...overrides,
	}
}

async function mountView(query?: Record<string, string>) {
	const pinia = createPinia()
	setActivePinia(pinia)
	const router = createRouter({
		history: createMemoryHistory(),
		routes: [
			{ path: '/trips', name: RouteName.Trips, component: TripsView },
			{ path: '/trip/:tripId', name: RouteName.Trip, component: { template: '<div />' } },
		],
	})
	await router.push({ name: RouteName.Trips, query })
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

	it('does not request routes in Summary when no trip has an estimated distance or fewer than two points', async () => {
		vi.mocked(api.listTrips).mockResolvedValue([
			aTripSummary({ id: 'routed', name: 'Fjord Loop', photoCount: 10 }),
			aTripSummary({ id: 'single-stop', name: 'Harbour Walk', photoCount: 2 }),
			aTripSummary({ id: 'planned', name: 'Kyoto Plan', photoCount: 0 }),
		])
		vi.mocked(api.getTripsMap).mockResolvedValue([])
		vi.mocked(api.getTripsStats).mockResolvedValue({
			trips: [
				aStatItem({ id: 'routed', name: 'Fjord Loop', distanceM: 185_000, distanceEstimated: false }),
				aStatItem({ id: 'single-stop', name: 'Harbour Walk', distanceM: null, distanceEstimated: false, stops: 1 }),
				aStatItem({ id: 'planned', name: 'Kyoto Plan', distanceM: null, distanceEstimated: false, stops: 0, photos: 0, planned: true }),
			],
			visitedPlacesTotal: 0,
		})

		await mountView({ view: 'stats' })

		expect(api.getTripRoute).not.toHaveBeenCalled()
		expect(api.getTripsStats).toHaveBeenCalledTimes(1)
	})

	it('completes estimated routes sequentially one at a time and refreshes stats once at the end without reordering mid-way', async () => {
		vi.mocked(api.listTrips).mockResolvedValue([
			aTripSummary({ id: 'glacier', name: 'Glacier Trail', photoCount: 12 }),
			aTripSummary({ id: 'fjord', name: 'Fjord Loop', photoCount: 18 }),
		])
		vi.mocked(api.getTripsMap).mockResolvedValue([])

		const initialStats: TripsStats = {
			trips: [
				aStatItem({ id: 'glacier', name: 'Glacier Trail', distanceM: 150_000, distanceEstimated: true }),
				aStatItem({ id: 'fjord', name: 'Fjord Loop', distanceM: 80_000, distanceEstimated: true }),
			],
			visitedPlacesTotal: 0,
		}
		const finalStats: TripsStats = {
			trips: [
				aStatItem({ id: 'glacier', name: 'Glacier Trail', distanceM: 160_000, distanceEstimated: false }),
				aStatItem({ id: 'fjord', name: 'Fjord Loop', distanceM: 320_000, distanceEstimated: false }),
			],
			visitedPlacesTotal: 0,
		}
		const statsRefresh = Promise.withResolvers<TripsStats>()
		vi.mocked(api.getTripsStats)
			.mockResolvedValueOnce(initialStats)
			.mockReturnValueOnce(statsRefresh.promise)

		const routeGlacier = Promise.withResolvers<TripRoute>()
		const routeFjord = Promise.withResolvers<TripRoute>()
		vi.mocked(api.getTripRoute)
			.mockReturnValueOnce(routeGlacier.promise)
			.mockReturnValueOnce(routeFjord.promise)

		const wrapper = await mountView({ view: 'stats' })

		// Only the first estimated trip is in flight (never two at once).
		expect(api.getTripRoute).toHaveBeenCalledTimes(1)
		expect(api.getTripRoute).toHaveBeenNthCalledWith(1, 'glacier')
		expect(wrapper.findAll('.trips-stats__card-link').map((el) => el.text())).toEqual(['Glacier Trail', 'Fjord Loop'])

		// First route finishes: starts the second trip without shifting cards or dropping ≈ yet.
		routeGlacier.resolve({ distanceM: 160_000, segments: [], legs: [] })
		await flushPromises()

		expect(api.getTripRoute).toHaveBeenCalledTimes(2)
		expect(api.getTripRoute).toHaveBeenNthCalledWith(2, 'fjord')
		expect(wrapper.findAll('.trips-stats__card-link').map((el) => el.text())).toEqual(['Glacier Trail', 'Fjord Loop'])

		// Second route finishes: triggers a single final stats refresh; cards still have not jumped.
		routeFjord.resolve({ distanceM: 320_000, segments: [], legs: [] })
		await flushPromises()

		expect(api.getTripsStats).toHaveBeenCalledTimes(2)
		expect(wrapper.findAll('.trips-stats__card-link').map((el) => el.text())).toEqual(['Glacier Trail', 'Fjord Loop'])

		// Final stats resolve: cards update and reorder once, dropping ≈.
		statsRefresh.resolve(finalStats)
		await flushPromises()

		expect(wrapper.findAll('.trips-stats__card-link').map((el) => el.text())).toEqual(['Fjord Loop', 'Glacier Trail'])
		expect(wrapper.findAll('.trips-stats__card-value').map((el) => el.text())).toEqual(['320 km', '160 km'])
		expect(wrapper.get('.trips-stats__panel-line').text()).not.toContain('≈')
	})

	it('keeps failed and partial routes estimated without retries or error toasts and continues to remaining trips', async () => {
		vi.mocked(api.listTrips).mockResolvedValue([
			aTripSummary({ id: 'ok', name: 'Nordic Ring', photoCount: 15 }),
			aTripSummary({ id: 'broken', name: 'Storm Coast', photoCount: 10 }),
			aTripSummary({ id: 'partial', name: 'Valley Pass', photoCount: 8 }),
		])
		vi.mocked(api.getTripsMap).mockResolvedValue([])

		vi.mocked(api.getTripsStats)
			.mockResolvedValueOnce({
				trips: [
					aStatItem({ id: 'ok', name: 'Nordic Ring', distanceM: 100_000, distanceEstimated: true }),
					aStatItem({ id: 'broken', name: 'Storm Coast', distanceM: 80_000, distanceEstimated: true }),
					aStatItem({ id: 'partial', name: 'Valley Pass', distanceM: 60_000, distanceEstimated: true }),
				],
				visitedPlacesTotal: 0,
			})
			// Server persisted only `ok`; `partial` was incomplete so it stays estimated with its straight-line distance.
			.mockResolvedValueOnce({
				trips: [
					aStatItem({ id: 'ok', name: 'Nordic Ring', distanceM: 145_000, distanceEstimated: false }),
					aStatItem({ id: 'broken', name: 'Storm Coast', distanceM: 80_000, distanceEstimated: true }),
					aStatItem({ id: 'partial', name: 'Valley Pass', distanceM: 60_000, distanceEstimated: true }),
				],
				visitedPlacesTotal: 0,
			})

		vi.mocked(api.getTripRoute)
			.mockResolvedValueOnce({ distanceM: 145_000, segments: [], legs: [] })
			.mockRejectedValueOnce(new Error('OSRM timeout'))
			.mockResolvedValueOnce({ distanceM: 65_000, segments: [], legs: [] })

		const wrapper = await mountView({ view: 'stats' })

		// Each trip requested once (no retries) and no error reported.
		expect(api.getTripRoute).toHaveBeenCalledTimes(3)
		expect(vi.mocked(api.getTripRoute).mock.calls.map((c) => c[0])).toEqual(['ok', 'broken', 'partial'])
		expect(reportError).not.toHaveBeenCalled()

		const labelsByName = Object.fromEntries(wrapper.findAll('.trips-stats__card').map((card) => [
			card.get('.trips-stats__card-link').text(),
			card.get('.trips-stats__card-value').text(),
		]))
		expect(labelsByName['Nordic Ring']).toBe('145 km')
		expect(labelsByName['Storm Coast']).toBe('≈ 80 km')
		expect(labelsByName['Valley Pass']).toBe('≈ 60 km')
		expect(wrapper.get('.trips-stats__panel-line').text()).toContain('≈')
	})

	it('continues without duplicating when leaving and returning mid-request, and restarts if returning after the loop stopped', async () => {
		vi.mocked(api.listTrips).mockResolvedValue([
			aTripSummary({ id: 'first', name: 'First Trip', photoCount: 10 }),
			aTripSummary({ id: 'second', name: 'Second Trip', photoCount: 10 }),
		])
		vi.mocked(api.getTripsMap).mockResolvedValue([])
		const initial: TripsStats = {
			trips: [
				aStatItem({ id: 'first', name: 'First Trip', distanceM: 90_000, distanceEstimated: true }),
				aStatItem({ id: 'second', name: 'Second Trip', distanceM: 70_000, distanceEstimated: true }),
			],
			visitedPlacesTotal: 0,
		}
		const completed: TripsStats = {
			trips: [
				aStatItem({ id: 'first', name: 'First Trip', distanceM: 120_000, distanceEstimated: false }),
				aStatItem({ id: 'second', name: 'Second Trip', distanceM: 95_000, distanceEstimated: false }),
			],
			visitedPlacesTotal: 0,
		}
		vi.mocked(api.getTripsStats)
			.mockResolvedValueOnce(initial)
			.mockResolvedValueOnce(completed)

		const routeFirst = Promise.withResolvers<TripRoute>()
		const routeSecond = Promise.withResolvers<TripRoute>()
		vi.mocked(api.getTripRoute)
			.mockReturnValueOnce(routeFirst.promise)
			.mockReturnValueOnce(routeSecond.promise)

		const wrapper = await mountView({ view: 'stats' })
		const gridButton = () => wrapper.findAll('button.trips-view__mode-btn').find((btn) => btn.text().includes('Grid'))!
		const summaryButton = () => wrapper.findAll('button.trips-view__mode-btn').find((btn) => btn.text().includes('Summary'))!

		// Leave to Grid and come right back while `first` is still in flight: must NOT duplicate `first`.
		await gridButton().trigger('click')
		await summaryButton().trigger('click')
		await flushPromises()
		expect(api.getTripRoute).toHaveBeenCalledTimes(1)

		// Resolving `first` continues directly with `second`.
		routeFirst.resolve({ distanceM: 120_000, segments: [], legs: [] })
		await flushPromises()
		expect(api.getTripRoute).toHaveBeenCalledTimes(2)
		expect(api.getTripRoute).toHaveBeenNthCalledWith(2, 'second')

		// Now leave to Grid and let `second` resolve while away so the loop exits without refreshing stats.
		await gridButton().trigger('click')
		routeSecond.resolve({ distanceM: 95_000, segments: [], legs: [] })
		await flushPromises()
		expect(api.getTripsStats).toHaveBeenCalledTimes(1)

		// Returning to Summary after the loop cut off starts a new pass and refreshes stats at the end.
		vi.mocked(api.getTripRoute)
			.mockResolvedValueOnce({ distanceM: 120_000, segments: [], legs: [] })
			.mockResolvedValueOnce({ distanceM: 95_000, segments: [], legs: [] })
		await summaryButton().trigger('click')
		await flushPromises()

		expect(api.getTripRoute).toHaveBeenCalledTimes(4)
		expect(api.getTripsStats).toHaveBeenCalledTimes(2)
		expect(wrapper.get('.trips-stats__panel-line').text()).not.toContain('≈')
	})

	it('stops completing distances when unmounting mid-flight', async () => {
		vi.mocked(api.listTrips).mockResolvedValue([
			aTripSummary({ id: 'first', name: 'First Trip', photoCount: 10 }),
			aTripSummary({ id: 'second', name: 'Second Trip', photoCount: 10 }),
		])
		vi.mocked(api.getTripsMap).mockResolvedValue([])
		vi.mocked(api.getTripsStats).mockResolvedValue({
			trips: [
				aStatItem({ id: 'first', name: 'First Trip', distanceM: 90_000, distanceEstimated: true }),
				aStatItem({ id: 'second', name: 'Second Trip', distanceM: 70_000, distanceEstimated: true }),
			],
			visitedPlacesTotal: 0,
		})
		const routeUnmount = Promise.withResolvers<TripRoute>()
		vi.mocked(api.getTripRoute).mockReturnValueOnce(routeUnmount.promise)

		const wrapper = await mountView({ view: 'stats' })
		expect(api.getTripRoute).toHaveBeenCalledTimes(1)
		wrapper.unmount()
		routeUnmount.resolve({ distanceM: 120_000, segments: [], legs: [] })
		await flushPromises()

		expect(api.getTripRoute).toHaveBeenCalledTimes(1)
		expect(api.getTripsStats).toHaveBeenCalledTimes(1)
	})
})
