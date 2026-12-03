/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { groupByDay, photosWithoutPosition, tripRange } from '../../../src/models/trip.ts'
import { aTrip, aTripPhoto } from '../fixtures.ts'

describe('groupByDay', () => {
	it('groups the visible photos by the local date they were taken, in order', () => {
		const lateAtNight = aTripPhoto({ id: 'a', takenAt: '2026-08-12T23:59:00' })
		const justAfterMidnight = aTripPhoto({ id: 'b', takenAt: '2026-08-13T00:01:00' })
		const noon = aTripPhoto({ id: 'c', takenAt: '2026-08-13T12:30:00' })

		expect(groupByDay([noon, lateAtNight, justAfterMidnight])).toEqual([
			{ date: '2026-08-12', photos: [lateAtNight] },
			{ date: '2026-08-13', photos: [justAfterMidnight, noon] },
		])
	})

	it('puts undated photos last and leaves hidden ones out', () => {
		const undated = aTripPhoto({ id: 'u', takenAt: null })
		const dated = aTripPhoto({ id: 'd', takenAt: '2026-08-12T10:00:00' })
		const hidden = aTripPhoto({ id: 'h', takenAt: '2026-08-11T10:00:00', hidden: true })

		expect(groupByDay([undated, hidden, dated])).toEqual([
			{ date: '2026-08-12', photos: [dated] },
			{ date: null, photos: [undated] },
		])
	})
})

describe('tripRange', () => {
	const photos = [aTripPhoto({ takenAt: '2026-08-13T09:00:00' }), aTripPhoto({ takenAt: '2026-08-19T20:00:00' }), aTripPhoto({ takenAt: '2026-08-01T08:00:00', hidden: true })]

	it('takes the dates the user set', () => {
		expect(tripRange(aTrip({ startDate: '2026-08-12', endDate: '2026-08-20' }), photos)).toEqual({ start: '2026-08-12', end: '2026-08-20' })
	})

	it('falls back to the days of the visible photos, one side at a time', () => {
		expect(tripRange(aTrip(), photos)).toEqual({ start: '2026-08-13', end: '2026-08-19' })
		expect(tripRange(aTrip({ startDate: '2026-08-12' }), photos)).toEqual({ start: '2026-08-12', end: '2026-08-19' })
	})

	it('has no range without dates or photos', () => {
		expect(tripRange(aTrip(), [])).toEqual({ start: null, end: null })
	})
})

describe('photosWithoutPosition', () => {
	it('counts the visible photos that have no position', () => {
		expect(photosWithoutPosition([
			aTripPhoto({ latitude: 64.1, longitude: -21.9 }),
			aTripPhoto({ latitude: null, longitude: null }),
			aTripPhoto({ latitude: null, longitude: null, hidden: true }),
		])).toBe(1)
	})
})
