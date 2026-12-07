/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { countByTripFilter, filterTrips, isPlannedTrip, tripCoverCandidates, tripSummaryRange } from '../../../src/models/tripsFilter.ts'
import { aTripSummary } from '../fixtures.ts'

describe('tripsFilter', () => {
	it('classifies trips without visible photos as planned', () => {
		expect(isPlannedTrip(aTripSummary({ photoCount: 0 }))).toBe(true)
		expect(isPlannedTrip(aTripSummary({ photoCount: 4 }))).toBe(false)
	})

	it('derives the date range from explicit dates first and photo timestamps second', () => {
		expect(tripSummaryRange(aTripSummary({
			startDate: '2026-09-01',
			endDate: null,
			firstTakenAt: '2026-08-12T10:00:00',
			lastTakenAt: '2026-08-19T18:00:00',
		}))).toEqual({ start: '2026-09-01', end: '2026-08-19' })
	})

	it('orders cover photo candidates with explicit cover first without duplicates', () => {
		expect(tripCoverCandidates(aTripSummary({ coverPhotoId: 'p2', firstPhotoId: 'p1' }))).toEqual(['p2', 'p1'])
		expect(tripCoverCandidates(aTripSummary({ coverPhotoId: 'p1', firstPhotoId: 'p1' }))).toEqual(['p1'])
		expect(tripCoverCandidates(aTripSummary({ coverPhotoId: null, firstPhotoId: 'p1' }))).toEqual(['p1'])
		expect(tripCoverCandidates(aTripSummary({ coverPhotoId: null, firstPhotoId: null }))).toEqual([])
	})

	it('counts and filters by category and search query', () => {
		const trips = [
			aTripSummary({ id: 't1', name: 'Iceland Ring Road', photoCount: 12, shared: true }),
			aTripSummary({ id: 't2', name: 'Japan Autumn', notes: 'Kyoto temples', photoCount: 0, shared: false }),
			aTripSummary({ id: 't3', name: 'Lisbon Weekend', photoCount: 5, shared: false }),
		]

		expect(countByTripFilter(trips)).toEqual({ all: 3, planned: 1, photos: 2, shared: 1 })
		expect(filterTrips(trips, 'planned', '').map((t) => t.id)).toEqual(['t2'])
		expect(filterTrips(trips, 'photos', '').map((t) => t.id)).toEqual(['t1', 't3'])
		expect(filterTrips(trips, 'shared', '').map((t) => t.id)).toEqual(['t1'])
		expect(filterTrips(trips, 'all', 'kyoto').map((t) => t.id)).toEqual(['t2'])
	})
})
