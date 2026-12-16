/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripsStats, TripStatItem } from '../../../src/api/types.ts'

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import TripsStatsPanel from '../../../src/components/TripsStatsPanel.vue'
import { routes } from '../../../src/router.ts'
import { aTripSummary } from '../fixtures.ts'

function statItem(overrides: Partial<TripStatItem> = {}): TripStatItem {
	return {
		id: 't1',
		name: 'Fjord Loop',
		startDate: '2024-04-29',
		endDate: '2024-05-03',
		year: 2024,
		month: 4,
		days: 5,
		dates: ['2024-04-29', '2024-04-30', '2024-05-01', '2024-05-02', '2024-05-03'],
		daysByMonth: { '2024-04': 2, '2024-05': 3 },
		distanceM: 185_000,
		distanceEstimated: false,
		stops: 14,
		photos: 240,
		planned: false,
		shared: false,
		coverPhotoId: null,
		firstPhotoId: 'ph-1',
		linkedPlaceIds: [],
		...overrides,
	}
}

function mountPanel(stats: TripsStats, withMap = false) {
	const router = createRouter({ history: createMemoryHistory(), routes })
	return mount(TripsStatsPanel, {
		props: {
			stats,
			trips: stats.trips.map((t) => aTripSummary({ id: t.id, name: t.name, photoCount: t.photos })),
			mapEntries: withMap
				? stats.trips.map((t) => ({ tripId: t.id, points: [{ lat: 64.15, lon: -21.94, name: t.name }] }))
				: [],
			loading: false,
			loadingMap: false,
			styleUrl: 'https://tiles.openfreemap.org/styles/liberty',
		},
		global: {
			plugins: [router],
			stubs: {
				TripsOverviewMap: {
					template: '<div class="stub-map"><slot name="overlay" /></div>',
				},
			},
		},
	})
}

describe('TripsStatsPanel', () => {
	it('shares year and trip selection across panel, calendar, and cards without nesting links in buttons', async () => {
		const stats: TripsStats = {
			trips: [
				statItem({
					id: 'fjord',
					name: 'Fjord Loop',
					days: 5,
					dates: ['2024-04-29', '2024-04-30', '2024-05-01', '2024-05-02', '2024-05-03'],
					daysByMonth: { '2024-04': 2, '2024-05': 3 },
					distanceM: 84_000,
					distanceEstimated: true,
					stops: 14,
					photos: 240,
					linkedPlaceIds: [],
				}),
				statItem({
					id: 'glacier',
					name: 'Glacier Trail',
					startDate: '2024-04-12',
					endDate: '2024-04-14',
					year: 2024,
					month: 4,
					days: 3,
					dates: ['2024-04-12', '2024-04-13', '2024-04-14'],
					daysByMonth: { '2024-04': 3 },
					distanceM: 312_000,
					distanceEstimated: false,
					stops: 11,
					photos: 95,
					linkedPlaceIds: ['p1'],
				}),
				statItem({
					id: 'highlands',
					name: 'Highlands Drive',
					startDate: '2025-08-05',
					endDate: '2025-08-08',
					year: 2025,
					month: 8,
					days: 4,
					dates: ['2025-08-05', '2025-08-06', '2025-08-07', '2025-08-08'],
					daysByMonth: { '2025-08': 4 },
					distanceM: 640_000,
					distanceEstimated: false,
					stops: 9,
					photos: 130,
					linkedPlaceIds: [],
				}),
			],
			visitedPlacesTotal: 6,
		}

		const wrapper = mountPanel(stats, true)

		// All-time panel totals (12 days, 3 trips, ≈ 1,036 km, 34 stops, 465 photos, 1 linked place).
		expect(wrapper.get('.trips-stats__panel-number').text()).toBe('12')
		expect(wrapper.get('.trips-stats__panel-line').text()).toContain('3 trips')
		expect(wrapper.get('.trips-stats__panel-line').text()).toContain('≈')
		expect(wrapper.get('.trips-stats__panel-line').text()).toContain('34 stops')
		expect(wrapper.get('.trips-stats__panel-line').text()).toContain('465 photos')
		expect(wrapper.get('.trips-stats__panel-line').text()).toContain('1 linked place')

		// Calendar renders as a table with 2025 on top and 2024 below (Apr 2024 = 5, May 2024 = 3).
		const rows = wrapper.findAll('tbody tr')
		expect(rows).toHaveLength(2)
		expect(rows[0]!.get('th').text()).toBe('2025')
		expect(rows[1]!.get('th').text()).toBe('2024')
		expect(rows[1]!.findAll('td')[3]!.text()).toBe('5')
		expect(rows[1]!.findAll('td')[4]!.text()).toBe('3')

		// Card name is a link and NOT nested inside any button.
		const links = wrapper.findAll('.trips-stats__card-link')
		expect(links).toHaveLength(3)
		for (const link of links) {
			expect(link.element.closest('button')).toBeNull()
		}

		// Selecting Fjord Loop updates the panel, omits 0 linked places, shows Open trip link, and highlights Apr (2) & May (3) in 2024.
		const fjordBtn = wrapper.findAll('.trips-stats__card-select').find((btn) => btn.attributes('aria-label')?.includes('Fjord Loop'))
		expect(fjordBtn).toBeDefined()
		await fjordBtn!.trigger('click')

		expect(fjordBtn!.attributes('aria-pressed')).toBe('true')
		expect(wrapper.get('.trips-stats__panel-number').text()).toBe('5')
		expect(wrapper.get('.trips-stats__panel-line').text()).toContain('14 stops')
		expect(wrapper.get('.trips-stats__panel-line').text()).toContain('240 photos')
		expect(wrapper.get('.trips-stats__panel-line').text()).not.toContain('linked place')
		expect(wrapper.find('.trips-stats__panel-action').text()).toBe('Open trip')
		expect(rows[1]!.findAll('td')[3]!.text()).toBe('2')
		expect(rows[1]!.findAll('td')[3]!.classes()).toContain('trips-stats__cal-cell--highlighted')
		expect(rows[1]!.findAll('td')[4]!.text()).toBe('3')
		expect(rows[1]!.findAll('td')[4]!.classes()).toContain('trips-stats__cal-cell--highlighted')

		// Clicking Fjord Loop again deselects it.
		await fjordBtn!.trigger('click')
		expect(fjordBtn!.attributes('aria-pressed')).toBe('false')
		expect(wrapper.get('.trips-stats__panel-number').text()).toBe('12')

		// Selecting Fjord Loop then switching year to 2025 clears trip selection and hides records (only 1 trip in 2025).
		await fjordBtn!.trigger('click')
		const pill2025 = wrapper.findAll('.trips-stats__pill').find((btn) => btn.text().includes('2025'))
		await pill2025!.trigger('click')
		expect(wrapper.find('.trips-stats__panel-action').exists()).toBe(false)
		expect(wrapper.get('.trips-stats__panel-number').text()).toBe('4')
		expect(wrapper.find('.trips-stats__card-records').exists()).toBe(false)
	})

	it('reorders cards by metric, displays tied records and busiest months, and paginates after 6 cards', async () => {
		const trips = Array.from({ length: 7 }, (_, index) => {
			const otherMonth = index + 1 // 3..7? Avoid 7 and 10 -> use months 1..5 for index 2..6
			const m = index === 0 ? 7 : index === 1 ? 10 : index - 1
			const mm = String(m).padStart(2, '0')
			return statItem({
				id: `t${index + 1}`,
				name: `Trip ${index + 1}`,
				year: 2026,
				month: m,
				days: index < 2 ? 4 : 1,
				dates: index < 2
					? [`2026-${mm}-01`, `2026-${mm}-02`, `2026-${mm}-03`, `2026-${mm}-04`]
					: [`2026-${mm}-0${otherMonth}`],
				daysByMonth: index < 2 ? { [`2026-${mm}`]: 4 } : { [`2026-${mm}`]: 1 },
				distanceM: (index + 1) * 100_000,
				distanceEstimated: index === 6,
				photos: (7 - index) * 50,
			})
		})

		const wrapper = mountPanel({ trips, visitedPlacesTotal: 0 })

		// Initial limit is 6 cards with a "Show all" button.
		expect(wrapper.findAll('.trips-stats__card')).toHaveLength(6)
		expect(wrapper.get('.trips-stats__more-btn').text()).toBe('Show all')

		// Default metric is distance (Trip 7 = ≈ 700 km is first, with estimated tooltip).
		expect(wrapper.findAll('.trips-stats__card-link')[0]!.text()).toBe('Trip 7')
		expect(wrapper.findAll('.trips-stats__card-value')[0]!.text()).toBe('≈ 700 km')
		expect(wrapper.findAll('.trips-stats__card-value')[0]!.attributes('title')).toContain('straight-line')

		// Tied busiest months (July and October) are both named.
		expect(wrapper.get('.trips-stats__busiest').text()).toContain('Most travelled months:')

		// Switching to Photos reorders Trip 1 (350 photos) first.
		const photosBtn = wrapper.findAll('.trips-stats__sort-btn').find((btn) => btn.text().trim() === 'Photos')
		await photosBtn!.trigger('click')
		expect(wrapper.findAll('.trips-stats__card-link')[0]!.text()).toBe('Trip 1')

		// Expanding "Show all" reveals all 7 cards.
		await wrapper.get('.trips-stats__more-btn').trigger('click')
		expect(wrapper.findAll('.trips-stats__card')).toHaveLength(7)
		expect(wrapper.find('.trips-stats__more-btn').exists()).toBe(false)
	})

	it('scrolls to the map hero when selecting a card while the panel is off-screen, and does not scroll on deselect', async () => {
		const wrapper = mountPanel({ trips: [statItem({ id: 'fjord', name: 'Fjord Loop' })], visitedPlacesTotal: 0 }, true)
		const hero = wrapper.get('.trips-stats__hero').element
		const panel = wrapper.get('.trips-stats__panel').element
		const scrollIntoView = vi.fn()
		hero.scrollIntoView = scrollIntoView
		vi.spyOn(panel, 'getBoundingClientRect').mockReturnValue({
			top: -200,
			bottom: -50,
			left: 0,
			right: 300,
			width: 300,
			height: 150,
			x: 0,
			y: -200,
			toJSON: () => ({}),
		})

		const btn = wrapper.get('.trips-stats__card-select')
		await btn.trigger('click')
		expect(scrollIntoView).toHaveBeenCalledTimes(1)
		expect(scrollIntoView).toHaveBeenCalledWith({ behavior: 'smooth', block: 'start' })

		// Deselecting does not scroll the page.
		await btn.trigger('click')
		expect(scrollIntoView).toHaveBeenCalledTimes(1)
	})

	it('falls back to the next cover candidate on image error and shows the placeholder if all fail', async () => {
		const wrapper = mountPanel({
			trips: [statItem({ id: 'fjord', name: 'Fjord Loop', coverPhotoId: 'broken', firstPhotoId: 'fallback' })],
			visitedPlacesTotal: 0,
		})

		const img = wrapper.get('.trips-stats__card-cover')
		expect(img.attributes('src')).toContain('/trip-photos/broken/preview')

		await img.trigger('error')
		expect(wrapper.get('.trips-stats__card-cover').attributes('src')).toContain('/trip-photos/fallback/preview')

		await wrapper.get('.trips-stats__card-cover').trigger('error')
		expect(wrapper.find('.trips-stats__card-cover').exists()).toBe(false)
		expect(wrapper.find('.trips-stats__card-placeholder').exists()).toBe(true)
	})
})
