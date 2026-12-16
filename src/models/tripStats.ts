/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripStatItem } from '../api/types.ts'

export type TopTripSort = 'distance' | 'days' | 'photos'

export interface CalendarCellTrip {
	id: string
	name: string
	days: number
}

export interface CalendarCell {
	year: number
	/** 1 = January .. 12 = December. */
	month: number
	/** Unique travel days in this year-month (a date shared by two trips counts once). */
	days: number
	/** Per-trip day counts touching this year-month, for hover tooltips. */
	trips: CalendarCellTrip[]
}

export interface CalendarRow {
	year: number
	months: CalendarCell[]
}

export interface BusiestMonths {
	/** 1 = January .. 12 = December; holds every tied month when several share the maximum. */
	months: number[]
	days: number
}

export interface TripRecords {
	longestByDays: Set<string>
	furthestByDistance: Set<string>
	mostPhotos: Set<string>
}

export interface TravelStatsSummary {
	tripCount: number
	totalDays: number
	totalDistanceM: number
	distanceEstimated: boolean
	totalStops: number
	totalPhotos: number
	linkedPlacesCount: number
	busiestMonths: BusiestMonths
	records: TripRecords
}

function parseYearMonth(ym: string): { year: number, month: number } | null {
	const year = Number(ym.slice(0, 4))
	const month = Number(ym.slice(5, 7))
	if (!Number.isInteger(year) || year <= 0 || !Number.isInteger(month) || month < 1 || month > 12) {
		return null
	}
	return { year, month }
}

/** Unique ISO calendar dates of a trip, if the API supplied them. */
function tripDates(trip: TripStatItem): string[] {
	return Array.isArray(trip.dates) ? trip.dates : []
}

/** Calendar years touched by a trip (from `dates`, `daysByMonth`, or fallback `trip.year`). */
export function tripYears(trip: TripStatItem): number[] {
	const years = new Set<number>()
	for (const date of tripDates(trip)) {
		const parsed = parseYearMonth(date)
		if (parsed !== null) {
			years.add(parsed.year)
		}
	}
	if (years.size === 0) {
		for (const ym of Object.keys(trip.daysByMonth)) {
			const parsed = parseYearMonth(ym)
			if (parsed !== null) {
				years.add(parsed.year)
			}
		}
	}
	if (years.size === 0 && trip.year !== null) {
		years.add(trip.year)
	}
	return [...years].sort((a, b) => a - b)
}

/** Distinct trip years sorted newest first. */
export function availableYears(trips: readonly TripStatItem[]): number[] {
	const years = new Set<number>()
	for (const trip of trips) {
		for (const year of tripYears(trip)) {
			years.add(year)
		}
	}
	return [...years].sort((a, b) => b - a)
}

/** Trips touching `year`, or all trips when `year` is null. */
export function filterStatsByYear(trips: readonly TripStatItem[], year: number | null): TripStatItem[] {
	if (year === null) {
		return [...trips]
	}
	return trips.filter((trip) => tripYears(trip).includes(year))
}

/** Ranks trips by the chosen metric (`distance`, `days`, or `photos`). */
export function sortTripsByMetric(trips: readonly TripStatItem[], by: TopTripSort = 'distance'): TripStatItem[] {
	return [...trips].sort((a, b) => {
		if (by === 'days') {
			return b.days - a.days || (b.distanceM ?? -1) - (a.distanceM ?? -1) || b.photos - a.photos || a.name.localeCompare(b.name)
		}
		if (by === 'photos') {
			return b.photos - a.photos || b.days - a.days || (b.distanceM ?? -1) - (a.distanceM ?? -1) || a.name.localeCompare(b.name)
		}
		return (b.distanceM ?? -1) - (a.distanceM ?? -1) || b.days - a.days || b.photos - a.photos || a.name.localeCompare(b.name)
	})
}

/** Days a single trip spends in a given `(year, month)` cell. */
export function tripDaysInYearMonth(trip: TripStatItem, year: number, month: number): number {
	const ym = `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}`
	const dates = tripDates(trip)
	if (dates.length > 0) {
		let count = 0
		for (const date of dates) {
			if (date.startsWith(ym)) {
				count++
			}
		}
		return count
	}
	return trip.daysByMonth[ym] ?? 0
}

/**
 * Builds the `year × 12 months` calendar matrix (newest year first).
 * A date shared by two trips counts once in the cell total, while every contributing trip is
 * listed in `cell.trips` for hover tooltips.
 */
export function buildCalendarRows(trips: readonly TripStatItem[]): CalendarRow[] {
	const years = availableYears(trips)
	return years.map((year) => {
		const months: CalendarCell[] = Array.from({ length: 12 }, (_, index) => {
			const month = index + 1
			const ym = `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}`
			const uniqueDates = new Set<string>()
			let fallbackDays = 0
			const cellTrips: CalendarCellTrip[] = []

			for (const trip of trips) {
				const dates = tripDates(trip)
				if (dates.length > 0) {
					let tripMonthDays = 0
					for (const date of dates) {
						if (date.startsWith(ym)) {
							uniqueDates.add(date)
							tripMonthDays++
						}
					}
					if (tripMonthDays > 0) {
						cellTrips.push({ id: trip.id, name: trip.name, days: tripMonthDays })
					}
				} else {
					const count = trip.daysByMonth[ym] ?? 0
					if (count > 0) {
						fallbackDays += count
						cellTrips.push({ id: trip.id, name: trip.name, days: count })
					}
				}
			}

			return {
				year,
				month,
				days: uniqueDates.size + fallbackDays,
				trips: cellTrips,
			}
		})
		return { year, months }
	})
}

function tiedMaxIds(trips: readonly TripStatItem[], valueOf: (trip: TripStatItem) => number): Set<string> {
	if (trips.length < 2) {
		return new Set()
	}
	let max = 0
	for (const trip of trips) {
		const value = valueOf(trip)
		if (value > max) {
			max = value
		}
	}
	if (max <= 0) {
		return new Set()
	}
	return new Set(trips.filter((trip) => valueOf(trip) === max).map((trip) => trip.id))
}

/**
 * Aggregates deduplicated day totals, distance, stops, photos, linked places, busiest month(s),
 * and records (with ties) for the active trips. When `selectedYear` is set, day counts include
 * only calendar dates falling in that year.
 */
export function computeTravelStats(trips: readonly TripStatItem[], selectedYear: number | null = null): TravelStatsSummary {
	let totalDistanceM = 0
	let distanceEstimated = false
	let totalStops = 0
	let totalPhotos = 0
	const linkedPlaces = new Set<string>()

	const uniqueDates = new Set<string>()
	let fallbackTotalDays = 0
	const monthDates: Array<Set<string>> = Array.from({ length: 12 }, () => new Set<string>())
	const monthFallbackDays: number[] = Array.from({ length: 12 }, () => 0)

	for (const trip of trips) {
		const distance = trip.distanceM ?? 0
		totalDistanceM += distance
		if (distance > 0 && trip.distanceEstimated) {
			distanceEstimated = true
		}
		totalStops += trip.stops
		totalPhotos += trip.photos
		for (const placeId of trip.linkedPlaceIds) {
			linkedPlaces.add(placeId)
		}

		const dates = tripDates(trip)
		if (dates.length > 0) {
			for (const date of dates) {
				const parsed = parseYearMonth(date)
				if (parsed === null) {
					continue
				}
				if (selectedYear !== null && parsed.year !== selectedYear) {
					continue
				}
				uniqueDates.add(date)
				monthDates[parsed.month - 1]!.add(date)
			}
		} else {
			const monthEntries = Object.entries(trip.daysByMonth)
			if (monthEntries.length > 0) {
				for (const [ym, count] of monthEntries) {
					const parsed = parseYearMonth(ym)
					if (parsed === null || count <= 0) {
						continue
					}
					if (selectedYear !== null && parsed.year !== selectedYear) {
						continue
					}
					fallbackTotalDays += count
					monthFallbackDays[parsed.month - 1] = (monthFallbackDays[parsed.month - 1] ?? 0) + count
				}
			} else if (selectedYear === null || trip.year === selectedYear) {
				fallbackTotalDays += trip.days
				if (trip.month !== null && trip.month >= 1 && trip.month <= 12) {
					monthFallbackDays[trip.month - 1] = (monthFallbackDays[trip.month - 1] ?? 0) + trip.days
				}
			}
		}
	}

	let maxMonthDays = 0
	const busiest: number[] = []
	for (let index = 0; index < 12; index++) {
		const days = monthDates[index]!.size + monthFallbackDays[index]!
		if (days > maxMonthDays) {
			maxMonthDays = days
			busiest.length = 0
			busiest.push(index + 1)
		} else if (days > 0 && days === maxMonthDays) {
			busiest.push(index + 1)
		}
	}

	return {
		tripCount: trips.length,
		totalDays: uniqueDates.size + fallbackTotalDays,
		totalDistanceM,
		distanceEstimated,
		totalStops,
		totalPhotos,
		linkedPlacesCount: linkedPlaces.size,
		busiestMonths: { months: busiest, days: maxMonthDays },
		records: {
			longestByDays: tiedMaxIds(trips, (trip) => trip.days),
			furthestByDistance: tiedMaxIds(trips, (trip) => trip.distanceM ?? 0),
			mostPhotos: tiedMaxIds(trips, (trip) => trip.photos),
		},
	}
}
