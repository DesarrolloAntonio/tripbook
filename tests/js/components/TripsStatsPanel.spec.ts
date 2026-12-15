/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripsStats, TripStatItem } from '../../../src/api/types.ts'

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import TripsStatsPanel from '../../../src/components/TripsStatsPanel.vue'
import { aTripSummary } from '../fixtures.ts'

function statItem(overrides: Partial<TripStatItem> = {}): TripStatItem {
	return {
		id: 't1',
		name: 'Iceland',
		startDate: '2026-08-10',
		endDate: '2026-08-14',
		year: 2026,
		month: 8,
		days: 5,
		daysByMonth: { '2026-08': 5 },
		distanceM: 420_000,
		distanceEstimated: false,
		stops: 7,
		photos: 95,
		planned: false,
		shared: false,
		coverPhotoId: null,
		firstPhotoId: 'ph-1',
		linkedPlaceIds: ['p1'],
		...overrides,
	}
}

const SAMPLE_STATS: TripsStats = {
	trips: [
		statItem({ id: 't1', name: 'Iceland', year: 2026, month: 8, days: 5, daysByMonth: { '2026-08': 5 }, distanceM: 420_000, photos: 95, linkedPlaceIds: ['p1'] }),
		statItem({ id: 't2', name: 'Lisbon', startDate: '2025-05-01', endDate: '2025-05-03', year: 2025, month: 5, days: 3, daysByMonth: { '2025-05': 3 }, distanceM: 80_000, photos: 150, linkedPlaceIds: ['p2'] }),
	],
	visitedPlacesTotal: 14,
}

describe('TripsStatsPanel', () => {
	it('renders KPIs, filters by year pill, and emits openTrip on highlight/top-trip click', async () => {
		const wrapper = mount(TripsStatsPanel, {
			props: {
				stats: SAMPLE_STATS,
				trips: [aTripSummary({ id: 't1', name: 'Iceland' }), aTripSummary({ id: 't2', name: 'Lisbon' })],
				mapEntries: [],
				loading: false,
				loadingMap: false,
				styleUrl: 'https://tiles.openfreemap.org/styles/liberty',
			},
			global: {
				stubs: { TripsOverviewMap: true },
			},
		})

		expect(wrapper.text()).toContain('All time')
		expect(wrapper.text()).toContain('2026')
		expect(wrapper.text()).toContain('2025')
		expect(wrapper.text()).toContain('14 visited in library')
		expect(wrapper.text()).toContain('500 km')
		expect(wrapper.text()).toContain('Trips by year')

		// Default top trips sort is distance (Iceland 420 km first); switching to Photos puts Lisbon (150 photos) first.
		expect(wrapper.find('.trips-stats__top-name').text()).toBe('Iceland')
		const photosSortBtn = wrapper.findAll('.trips-stats__sort-btn').find((btn) => btn.text().trim() === 'Photos')
		expect(photosSortBtn).toBeDefined()
		await photosSortBtn!.trigger('click')
		expect(wrapper.find('.trips-stats__top-name').text()).toBe('Lisbon')

		// Filter to 2025 using the year pill.
		const pill2025 = wrapper.findAll('.trips-stats__pill').find((btn) => btn.text().includes('2025'))
		expect(pill2025).toBeDefined()
		await pill2025!.trigger('click')

		expect(wrapper.text()).toContain('80 km')
		expect(wrapper.text()).toContain('linked to trips')
		expect(wrapper.text()).not.toContain('Trips by year')

		// Clicking a highlight emits openTrip for that trip.
		const highlightBtn = wrapper.find('.trips-stats__highlight-btn')
		await highlightBtn.trigger('click')
		expect(wrapper.emitted('openTrip')).toEqual([['t2']])

		// Clicking a top trip row also emits openTrip.
		const topBtn = wrapper.find('.trips-stats__top-item')
		await topBtn.trigger('click')
		expect(wrapper.emitted('openTrip')).toEqual([['t2'], ['t2']])
	})

	it('prefixes total and trip distances with ≈ when any trip uses a straight-line estimate', () => {
		const wrapper = mount(TripsStatsPanel, {
			props: {
				stats: {
					trips: [
						statItem({ id: 't1', name: 'Padron', distanceM: 265_000, distanceEstimated: true }),
					],
					visitedPlacesTotal: 3,
				},
				trips: [aTripSummary({ id: 't1', name: 'Padron' })],
				mapEntries: [],
				loading: false,
				loadingMap: false,
				styleUrl: 'https://tiles.openfreemap.org/styles/liberty',
			},
			global: {
				stubs: { TripsOverviewMap: true },
			},
		})

		expect(wrapper.text()).toContain('≈ 265 km')
		expect(wrapper.text()).toContain('Places in trips')
	})
})
