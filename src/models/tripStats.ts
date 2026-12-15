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
	totalStops: number
	totalPhotos: number
	linkedPlacesCount: number
	byYear: YearBucket[]
	byMonth: MonthBucket[]
	highlights: TravelHighlights
	topTrips: TripStatItem[]
}

const TOP_TRIPS_LIMIT = 5

/** Distinct trip years sorted newest first. */
export function availableYears(trips: readonly TripStatItem[]): number[] {
	const years = new Set<number>()
	for (const trip of trips) {
		if (trip.year !== null) {
			years.add(trip.year)
		}
	}
	return [...years].sort((a, b) => b - a)
}

/** Trips belonging to `year`, or all trips when `year` is null. */
export function filterStatsByYear(trips: readonly TripStatItem[], year: number | null): TripStatItem[] {
	if (year === null) {
		return [...trips]
	}
	return trips.filter((trip) => trip.year === year)
}

/** Aggregates totals, year/month distributions, records, and top trips for the given trip stats. */
export function computeTravelStats(trips: readonly TripStatItem[]): TravelStatsSummary {
	let withPhotosCount = 0
	let plannedCount = 0
	let sharedCount = 0
	let totalDays = 0
	let totalDistanceM = 0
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
		totalDays += trip.days
		const distance = trip.distanceM ?? 0
		totalDistanceM += distance
		totalStops += trip.stops
		totalPhotos += trip.photos
		for (const placeId of trip.linkedPlaceIds) {
			linkedPlaces.add(placeId)
		}

		if (trip.year !== null) {
			const bucket = yearMap.get(trip.year) ?? { year: trip.year, trips: 0, days: 0, distanceM: 0, photos: 0 }
			bucket.trips++
			bucket.days += trip.days
			bucket.distanceM += distance
			bucket.photos += trip.photos
			yearMap.set(trip.year, bucket)
		}
		if (trip.month !== null && trip.month >= 1 && trip.month <= 12) {
			const monthBucket = byMonth[trip.month - 1]!
			monthBucket.trips++
			monthBucket.days += trip.days
			monthBucket.distanceM += distance
			monthBucket.photos += trip.photos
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

	const topTrips = [...trips]
		.sort((a, b) => (b.distanceM ?? -1) - (a.distanceM ?? -1)
			|| b.days - a.days
			|| b.photos - a.photos
			|| a.name.localeCompare(b.name))
		.slice(0, TOP_TRIPS_LIMIT)

	return {
		tripCount: trips.length,
		withPhotosCount,
		plannedCount,
		sharedCount,
		totalDays,
		totalDistanceM,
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
