/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripStatItem } from '../../../src/api/types.ts'

import { describe, expect, it } from 'vitest'
import { availableYears, computeTravelStats, filterStatsByYear } from '../../../src/models/tripStats.ts'

function statTrip(overrides: Partial<TripStatItem> = {}): TripStatItem {
	return {
		id: 'trip-1',
		name: 'Iceland',
		startDate: '2026-08-10',
		endDate: '2026-08-14',
		year: 2026,
		month: 8,
		days: 5,
		daysByMonth: { '2026-08': 5 },
		distanceM: 450_000,
		distanceEstimated: false,
		stops: 8,
		photos: 120,
		planned: false,
		shared: false,
		coverPhotoId: null,
		firstPhotoId: 'photo-1',
		linkedPlaceIds: [],
		...overrides,
	}
}

describe('tripStats model', () => {
	it('lists distinct years newest first and filters by year', () => {
		const trips = [
			statTrip({ id: 'a', year: 2024, daysByMonth: { '2024-07': 4 } }),
			statTrip({ id: 'b', year: 2026, daysByMonth: { '2026-08': 5 } }),
			statTrip({ id: 'c', year: null, days: 0, daysByMonth: {} }),
			statTrip({ id: 'd', year: 2026, daysByMonth: { '2026-09': 3 } }),
		]

		expect(availableYears(trips)).toEqual([2026, 2024])
		expect(filterStatsByYear(trips, null).map((t) => t.id)).toEqual(['a', 'b', 'c', 'd'])
		expect(filterStatsByYear(trips, 2026).map((t) => t.id)).toEqual(['b', 'd'])
	})

	it('splits cross-month and cross-year trips accurately across months and years', () => {
		const crossMonth = statTrip({
			id: 'sevilla',
			name: 'Sevilla',
			startDate: '2022-09-26',
			endDate: '2022-10-03',
			year: 2022,
			month: 9,
			days: 8,
			daysByMonth: { '2022-09': 5, '2022-10': 3 },
		})
		const crossYear = statTrip({
			id: 'nye',
			name: 'New Year',
			startDate: '2025-12-30',
			endDate: '2026-01-02',
			year: 2025,
			month: 12,
			days: 4,
			daysByMonth: { '2025-12': 2, '2026-01': 2 },
		})

		const all = computeTravelStats([crossMonth])
		expect(all.totalDays).toBe(8)
		expect(all.byMonth[8]?.days).toBe(5)
		expect(all.byMonth[9]?.days).toBe(3)

		expect(availableYears([crossYear])).toEqual([2026, 2025])
		const only2026 = computeTravelStats(filterStatsByYear([crossYear], 2026), 2026)
		expect(only2026.totalDays).toBe(2)
		expect(only2026.byMonth[0]?.days).toBe(2)
		expect(only2026.byMonth[11]?.days).toBe(0)
	})

	it('aggregates totals, unique linked places, year/month buckets, highlights and top trips', () => {
		const trips = [
			statTrip({
				id: 'iceland',
				name: 'Iceland',
				year: 2026,
				month: 8,
				days: 5,
				distanceM: 450_000,
				stops: 8,
				photos: 120,
				shared: true,
				linkedPlaceIds: ['p1', 'p2'],
			}),
			statTrip({
				id: 'lisbon',
				name: 'Lisbon',
				year: 2025,
				month: 5,
				days: 3,
				daysByMonth: { '2025-05': 3 },
				distanceM: 60_000,
				stops: 4,
				photos: 240,
				linkedPlaceIds: ['p2', 'p3'],
			}),
			statTrip({
				id: 'japan',
				name: 'Japan',
				year: 2026,
				month: 8,
				days: 12,
				daysByMonth: { '2026-08': 12 },
				distanceM: null,
				stops: 6,
				photos: 0,
				planned: true,
				linkedPlaceIds: [],
			}),
		]

		const summary = computeTravelStats(trips)

		expect(summary.tripCount).toBe(3)
		expect(summary.withPhotosCount).toBe(2)
		expect(summary.plannedCount).toBe(1)
		expect(summary.sharedCount).toBe(1)
		expect(summary.totalDays).toBe(20)
		expect(summary.totalDistanceM).toBe(510_000)
		expect(summary.distanceEstimated).toBe(false)
		expect(summary.totalStops).toBe(18)
		expect(summary.totalPhotos).toBe(360)
		expect(summary.linkedPlacesCount).toBe(3)

		expect(summary.byYear).toEqual([
			{ year: 2025, trips: 1, days: 3, distanceM: 60_000, photos: 240 },
			{ year: 2026, trips: 2, days: 17, distanceM: 450_000, photos: 120 },
		])
		expect(summary.byMonth[7]).toEqual({ month: 8, trips: 2, days: 17, distanceM: 450_000, photos: 120 })
		expect(summary.byMonth[4]).toEqual({ month: 5, trips: 1, days: 3, distanceM: 60_000, photos: 240 })

		expect(summary.highlights.longestByDays?.id).toBe('japan')
		expect(summary.highlights.furthestByDistance?.id).toBe('iceland')
		expect(summary.highlights.mostPhotos?.id).toBe('lisbon')
		expect(summary.highlights.busiestMonth?.month).toBe(8)

		expect(summary.topTrips.map((t) => t.id)).toEqual(['iceland', 'lisbon', 'japan'])
	})
})
