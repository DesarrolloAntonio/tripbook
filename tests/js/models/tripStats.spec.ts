/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripStatItem } from '../../../src/api/types.ts'

import { describe, expect, it } from 'vitest'
import {
	availableYears,
	buildCalendarRows,
	computeTravelStats,
	filterStatsByYear,
	sortTripsByMetric,
	tripDaysInYearMonth,
} from '../../../src/models/tripStats.ts'

function statTrip(overrides: Partial<TripStatItem> = {}): TripStatItem {
	return {
		id: 'trip-1',
		name: 'Iceland',
		startDate: '2026-08-10',
		endDate: '2026-08-14',
		year: 2026,
		month: 8,
		days: 5,
		dates: ['2026-08-10', '2026-08-11', '2026-08-12', '2026-08-13', '2026-08-14'],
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
			statTrip({ id: 'a', year: 2024, dates: ['2024-07-01', '2024-07-02'], daysByMonth: { '2024-07': 2 } }),
			statTrip({ id: 'b', year: 2026, dates: ['2026-08-10'], daysByMonth: { '2026-08': 1 } }),
			statTrip({ id: 'c', year: null, days: 0, dates: [], daysByMonth: {} }),
			statTrip({ id: 'd', year: 2026, dates: ['2026-09-05'], daysByMonth: { '2026-09': 1 } }),
		]

		expect(availableYears(trips)).toEqual([2026, 2024])
		expect(filterStatsByYear(trips, null).map((t) => t.id)).toEqual(['a', 'b', 'c', 'd'])
		expect(filterStatsByYear(trips, 2026).map((t) => t.id)).toEqual(['b', 'd'])
	})

	it('splits cross-month and cross-year trips accurately across calendar rows and per-year totals', () => {
		const fjord = statTrip({
			id: 'fjord',
			name: 'Fjord Loop',
			startDate: '2024-04-29',
			endDate: '2024-05-03',
			year: 2024,
			month: 4,
			days: 5,
			dates: ['2024-04-29', '2024-04-30', '2024-05-01', '2024-05-02', '2024-05-03'],
			daysByMonth: { '2024-04': 2, '2024-05': 3 },
		})
		const crossYear = statTrip({
			id: 'winter',
			name: 'Winter Crossing',
			startDate: '2025-12-30',
			endDate: '2026-01-02',
			year: 2025,
			month: 12,
			days: 4,
			dates: ['2025-12-30', '2025-12-31', '2026-01-01', '2026-01-02'],
			daysByMonth: { '2025-12': 2, '2026-01': 2 },
		})

		expect(tripDaysInYearMonth(fjord, 2024, 4)).toBe(2)
		expect(tripDaysInYearMonth(fjord, 2024, 5)).toBe(3)

		const rows = buildCalendarRows([fjord, crossYear])
		expect(rows.map((r) => r.year)).toEqual([2026, 2025, 2024])
		expect(rows[0]!.months[0]!.days).toBe(2) // Jan 2026
		expect(rows[1]!.months[11]!.days).toBe(2) // Dec 2025
		expect(rows[2]!.months[3]!.days).toBe(2) // Apr 2024
		expect(rows[2]!.months[4]!.days).toBe(3) // May 2024

		const only2026 = computeTravelStats(filterStatsByYear([crossYear], 2026), 2026)
		expect(only2026.totalDays).toBe(2)
		expect(only2026.busiestMonths).toEqual({ months: [1], days: 2 })
	})

	it('counts a date shared by two trips only once in totals, calendar cells, and busiest months', () => {
		const first = statTrip({
			id: 'a',
			name: 'Trip A',
			days: 3,
			dates: ['2026-07-01', '2026-07-02', '2026-07-03'],
			daysByMonth: { '2026-07': 3 },
		})
		const overlapping = statTrip({
			id: 'b',
			name: 'Trip B',
			days: 2,
			dates: ['2026-07-03', '2026-07-04'],
			daysByMonth: { '2026-07': 2 },
		})

		const summary = computeTravelStats([first, overlapping])
		expect(summary.totalDays).toBe(4)
		expect(summary.busiestMonths).toEqual({ months: [7], days: 4 })

		const rows = buildCalendarRows([first, overlapping])
		const july = rows[0]!.months[6]!
		expect(july.days).toBe(4)
		expect(july.trips).toEqual([
			{ id: 'a', name: 'Trip A', days: 3 },
			{ id: 'b', name: 'Trip B', days: 2 },
		])
	})

	it('handles ties in records and busiest months, and omits records when only one trip is shown', () => {
		const a = statTrip({
			id: 'a',
			name: 'Westfjords',
			days: 4,
			dates: ['2026-06-10', '2026-06-11', '2026-06-12', '2026-06-13'],
			daysByMonth: { '2026-06': 4 },
			distanceM: 420_000,
			photos: 160,
			linkedPlaceIds: ['p1'],
		})
		const b = statTrip({
			id: 'b',
			name: 'Ring Road',
			days: 4,
			dates: ['2026-09-14', '2026-09-15', '2026-09-16', '2026-09-17'],
			daysByMonth: { '2026-09': 4 },
			distanceM: 420_000,
			photos: 160,
			linkedPlaceIds: ['p1', 'p2'],
		})

		const tied = computeTravelStats([a, b])
		expect(tied.busiestMonths).toEqual({ months: [6, 9], days: 4 })
		expect(tied.records.longestByDays).toEqual(new Set(['a', 'b']))
		expect(tied.records.furthestByDistance).toEqual(new Set(['a', 'b']))
		expect(tied.records.mostPhotos).toEqual(new Set(['a', 'b']))
		expect(tied.linkedPlacesCount).toBe(2)

		const single = computeTravelStats([a])
		expect(single.records.longestByDays.size).toBe(0)
		expect(single.records.furthestByDistance.size).toBe(0)
		expect(single.records.mostPhotos.size).toBe(0)
	})

	it('sorts trips by distance, days, or photos without capping the list', () => {
		const trips = [
			statTrip({ id: 't1', name: 'Short', days: 2, distanceM: 50_000, photos: 300 }),
			statTrip({ id: 't2', name: 'Long', days: 10, distanceM: 200_000, photos: 50 }),
			statTrip({ id: 't3', name: 'Far', days: 4, distanceM: 900_000, photos: 100 }),
		]

		expect(sortTripsByMetric(trips, 'distance').map((t) => t.id)).toEqual(['t3', 't2', 't1'])
		expect(sortTripsByMetric(trips, 'days').map((t) => t.id)).toEqual(['t2', 't3', 't1'])
		expect(sortTripsByMetric(trips, 'photos').map((t) => t.id)).toEqual(['t1', 't3', 't2'])
	})
})
