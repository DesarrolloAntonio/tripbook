/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripStatItem } from '../api/types.ts'

export interface YearBucket {
	year: number
	trips: number
	days: number
	distanceM: number
	photos: number
}

export interface MonthBucket {
	/** 1 = January .. 12 = December. */
	month: number
	trips: number
	days: number
	distanceM: number
	photos: number
}

export interface TravelHighlights {
	longestByDays: TripStatItem | null
	furthestByDistance: TripStatItem | null
	mostPhotos: TripStatItem | null
	busiestMonth: MonthBucket | null
}

export interface TravelStatsSummary {
	tripCount: number
	withPhotosCount: number
	plannedCount: number
	sharedCount: number
	totalDays: number
	totalDistanceM: number
	distanceEstimated: boolean
	totalStops: number
	totalPhotos: number
	linkedPlacesCount: number
	byYear: YearBucket[]
	byMonth: MonthBucket[]
	highlights: TravelHighlights
	topTrips: TripStatItem[]
}

export type TopTripSort = 'distance' | 'days' | 'photos'

const TOP_TRIPS_LIMIT = 5

/** Ranks trips by the chosen metric (`distance`, `days`, or `photos`), capped at `limit`. */
export function sortTopTrips(trips: readonly TripStatItem[], by: TopTripSort = 'distance', limit: number = TOP_TRIPS_LIMIT): TripStatItem[] {
	return [...trips]
		.sort((a, b) => {
			if (by === 'days') {
				return b.days - a.days || (b.distanceM ?? -1) - (a.distanceM ?? -1) || b.photos - a.photos || a.name.localeCompare(b.name)
			}
			if (by === 'photos') {
				return b.photos - a.photos || b.days - a.days || (b.distanceM ?? -1) - (a.distanceM ?? -1) || a.name.localeCompare(b.name)
			}
			return (b.distanceM ?? -1) - (a.distanceM ?? -1) || b.days - a.days || b.photos - a.photos || a.name.localeCompare(b.name)
		})
		.slice(0, limit)
}

/** Calendar years touched by a trip (all months in `daysByMonth`, falling back to `trip.year`). */
export function tripYears(trip: TripStatItem): number[] {
	const years = new Set<number>()
	for (const ym of Object.keys(trip.daysByMonth)) {
		const parsed = Number(ym.slice(0, 4))
		if (Number.isInteger(parsed) && parsed > 0) {
			years.add(parsed)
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

/**
 * Aggregates totals, year/month distributions, records, and top trips for the given trip stats.
 * When `selectedYear` is given, per-month and total day counts include only days falling in that year.
 */
export function computeTravelStats(trips: readonly TripStatItem[], selectedYear: number | null = null): TravelStatsSummary {
	let withPhotosCount = 0
	let plannedCount = 0
	let sharedCount = 0
	let totalDays = 0
	let totalDistanceM = 0
	let distanceEstimated = false
	let totalStops = 0
	let totalPhotos = 0
	const linkedPlaces = new Set<string>()
	const yearMap = new Map<number, YearBucket>()
	const byMonth: MonthBucket[] = Array.from({ length: 12 }, (_, index) => ({
		month: index + 1,
		trips: 0,
		days: 0,
		distanceM: 0,
		photos: 0,
	}))

	let longestByDays: TripStatItem | null = null
	let furthestByDistance: TripStatItem | null = null
	let mostPhotos: TripStatItem | null = null

	for (const trip of trips) {
		if (trip.planned) {
			plannedCount++
		} else {
			withPhotosCount++
		}
		if (trip.shared) {
			sharedCount++
		}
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

		const monthEntries = Object.entries(trip.daysByMonth)
		if (monthEntries.length > 0) {
			const seenYears = new Set<number>()
			const seenMonths = new Set<number>()
			for (const [ym, count] of monthEntries) {
				const entryYear = Number(ym.slice(0, 4))
				const entryMonth = Number(ym.slice(5, 7))
				if (!Number.isInteger(entryYear) || !Number.isInteger(entryMonth) || entryMonth < 1 || entryMonth > 12 || count <= 0) {
					continue
				}
				if (selectedYear !== null && entryYear !== selectedYear) {
					continue
				}
				totalDays += count
				const yearBucket = yearMap.get(entryYear) ?? { year: entryYear, trips: 0, days: 0, distanceM: 0, photos: 0 }
				yearBucket.days += count
				if (!seenYears.has(entryYear)) {
					seenYears.add(entryYear)
					yearBucket.trips++
					yearBucket.distanceM += distance
					yearBucket.photos += trip.photos
				}
				yearMap.set(entryYear, yearBucket)

				const monthBucket = byMonth[entryMonth - 1]!
				monthBucket.days += count
				if (!seenMonths.has(entryMonth)) {
					seenMonths.add(entryMonth)
					monthBucket.trips++
					monthBucket.distanceM += distance
					monthBucket.photos += trip.photos
				}
			}
		} else {
			totalDays += trip.days
			if (trip.year !== null && (selectedYear === null || trip.year === selectedYear)) {
				const bucket = yearMap.get(trip.year) ?? { year: trip.year, trips: 0, days: 0, distanceM: 0, photos: 0 }
				bucket.trips++
				bucket.days += trip.days
				bucket.distanceM += distance
				bucket.photos += trip.photos
				yearMap.set(trip.year, bucket)
			}
			if (trip.month !== null && trip.month >= 1 && trip.month <= 12 && (selectedYear === null || trip.year === selectedYear)) {
				const monthBucket = byMonth[trip.month - 1]!
				monthBucket.trips++
				monthBucket.days += trip.days
				monthBucket.distanceM += distance
				monthBucket.photos += trip.photos
			}
		}

		if (trip.days > 0 && (
			longestByDays === null
			|| trip.days > longestByDays.days
			|| (trip.days === longestByDays.days && distance > (longestByDays.distanceM ?? 0))
		)) {
			longestByDays = trip
		}
		if (distance > 0 && (furthestByDistance === null || distance > (furthestByDistance.distanceM ?? 0))) {
			furthestByDistance = trip
		}
		if (trip.photos > 0 && (mostPhotos === null || trip.photos > mostPhotos.photos)) {
			mostPhotos = trip
		}
	}

	const byYear = [...yearMap.values()].sort((a, b) => a.year - b.year)
	let busiestMonth: MonthBucket | null = null
	for (const bucket of byMonth) {
		if (bucket.trips === 0) {
			continue
		}
		if (
			busiestMonth === null
			|| bucket.days > busiestMonth.days
			|| (bucket.days === busiestMonth.days && bucket.trips > busiestMonth.trips)
		) {
			busiestMonth = bucket
		}
	}

	const topTrips = sortTopTrips(trips, 'distance')

	return {
		tripCount: trips.length,
		withPhotosCount,
		plannedCount,
		sharedCount,
		totalDays,
		totalDistanceM,
		distanceEstimated,
		totalStops,
		totalPhotos,
		linkedPlacesCount: linkedPlaces.size,
		byYear,
		byMonth,
		highlights: {
			longestByDays,
			furthestByDistance,
			mostPhotos,
			busiestMonth,
		},
		topTrips,
	}
}
