/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripSummary } from '../api/types.ts'
import type { TripRange } from './trip.ts'

export type TripFilter = 'all' | 'planned' | 'photos' | 'shared'

export function isPlannedTrip(trip: TripSummary): boolean {
	return trip.photoCount === 0
}

/** Explicit dates first, falling back to the visible photo capture span. */
export function tripSummaryRange(trip: TripSummary): TripRange {
	return {
		start: trip.startDate ?? trip.firstTakenAt?.slice(0, 10) ?? null,
		end: trip.endDate ?? trip.lastTakenAt?.slice(0, 10) ?? null,
	}
}

/** Cover photo candidate order: explicit cover first, then the first visible photo. */
export function tripCoverCandidates(trip: Pick<TripSummary, 'coverPhotoId' | 'firstPhotoId'>): string[] {
	const ids: string[] = []
	if (trip.coverPhotoId !== null) {
		ids.push(trip.coverPhotoId)
	}
	if (trip.firstPhotoId !== null && trip.firstPhotoId !== trip.coverPhotoId) {
		ids.push(trip.firstPhotoId)
	}
	return ids
}

export function countByTripFilter(trips: readonly TripSummary[]): Record<TripFilter, number> {
	let planned = 0
	let photos = 0
	let shared = 0
	for (const trip of trips) {
		if (isPlannedTrip(trip)) {
			planned++
		} else {
			photos++
		}
		if (trip.shared) {
			shared++
		}
	}
	return { all: trips.length, planned, photos, shared }
}

export function filterTrips(trips: readonly TripSummary[], filter: TripFilter, search: string): TripSummary[] {
	const query = search.trim().toLowerCase()
	return trips.filter((trip) => {
		if (filter === 'planned' && !isPlannedTrip(trip)) {
			return false
		}
		if (filter === 'photos' && isPlannedTrip(trip)) {
			return false
		}
		if (filter === 'shared' && !trip.shared) {
			return false
		}
		if (query === '') {
			return true
		}
		const haystack = `${trip.name}\n${trip.notes ?? ''}`.toLowerCase()
		return haystack.includes(query)
	})
}

/**
 * Orders trips the same way as the Trips dashboard widget: upcoming/ongoing soonest first,
 * followed by recent past trips (most recent end/start first) and undated trips (most recently updated first).
 */
export function sortTripsForDisplay(trips: readonly TripSummary[], today = new Date().toISOString().slice(0, 10)): TripSummary[] {
	const bucket = (trip: TripSummary): number => {
		const { start, end } = tripSummaryRange(trip)
		const anchorEnd = end ?? start
		if (anchorEnd === null) {
			return 2
		}
		return anchorEnd >= today ? 0 : 1
	}
	return [...trips].sort((a, b) => {
		const bucketA = bucket(a)
		const bucketB = bucket(b)
		if (bucketA !== bucketB) {
			return bucketA - bucketB
		}
		const rangeA = tripSummaryRange(a)
		const rangeB = tripSummaryRange(b)
		if (bucketA === 0) {
			const dateCmp = (rangeA.start ?? rangeA.end ?? '').localeCompare(rangeB.start ?? rangeB.end ?? '')
			if (dateCmp !== 0) {
				return dateCmp
			}
		} else if (bucketA === 1) {
			const dateCmp = (rangeB.end ?? rangeB.start ?? '').localeCompare(rangeA.end ?? rangeA.start ?? '')
			if (dateCmp !== 0) {
				return dateCmp
			}
		}
		return b.updatedAt.localeCompare(a.updatedAt) || b.id.localeCompare(a.id)
	})
}
