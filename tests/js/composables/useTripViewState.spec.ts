/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripRoute } from '../../../src/api/types.ts'

import { describe, expect, it, vi } from 'vitest'
import { computed, ref } from 'vue'
import { useTripViewState } from '../../../src/composables/useTripViewState.ts'
import { daysWithStops, stopsOf } from '../../../src/models/tripStops.ts'
import { ALL_DAYS } from '../../../src/utils/stopLabels.ts'
import { aStop, aTrip, aTripPhoto } from '../fixtures.ts'

const FULL_ROUTE: TripRoute = { distanceM: 25_000, segments: [], legs: [] }
const DAY1_ROUTE: TripRoute = { distanceM: 9_000, segments: [], legs: [] }

function makeState(canOpenPhotos?: () => boolean) {
	const trip = ref(aTrip({ id: 't1' }))
	const rawStops = ref([aStop({ id: 's1', name: 'Geysir' }), aStop({ id: 's2', name: 'Vik' })])
	const rawPhotos = ref([
		aTripPhoto({ id: 'p1', stopId: 's1', takenAt: '2026-08-12T10:00:00', latitude: 64.31, longitude: -20.3 }),
		aTripPhoto({ id: 'p2', stopId: 's1', takenAt: '2026-08-12T10:05:00', latitude: 64.31, longitude: -20.3 }),
		aTripPhoto({ id: 'p3', stopId: 's2', takenAt: '2026-08-14T15:00:00', latitude: 63.42, longitude: -19.01 }),
	])
	const stops = computed(() => stopsOf(rawStops.value, rawPhotos.value))
	const days = computed(() => daysWithStops(stops.value, rawPhotos.value, trip.value))
	const onUnfoldDay = vi.fn()
	const state = useTripViewState({
		days,
		allPhotos: computed(() => rawPhotos.value),
		fullRoute: computed(() => FULL_ROUTE),
		dayRouteFor: (day) => day === '2026-08-12' ? DAY1_ROUTE : undefined,
		canOpenPhotos,
		onUnfoldDay,
	})
	return { state, rawStops, rawPhotos, onUnfoldDay }
}

describe('useTripViewState', () => {
	it('filters days, stops, map photos and route, and falls back to all days if the chosen day disappears', () => {
		const { state, rawPhotos, rawStops, onUnfoldDay } = makeState()

		expect(state.activeDay.value).toBe(ALL_DAYS)
		expect(state.shownDays.value).toHaveLength(2)
		expect(state.shownRoute.value).toEqual(FULL_ROUTE)

		state.selectDay('2026-08-12')
		expect(onUnfoldDay).toHaveBeenCalledWith('2026-08-12')
		expect(state.activeDay.value).toBe('2026-08-12')
		expect(state.shownStops.value.map((stop) => stop.stop.id)).toEqual(['s1'])
		expect(state.shownMapPhotos.value.map((photo) => photo.id)).toEqual(['p1', 'p2'])
		expect(state.shownRoute.value).toEqual(DAY1_ROUTE)

		// Remove day 1 photos and stop: activeDay falls back to ALL_DAYS.
		rawStops.value = [aStop({ id: 's2', name: 'Vik' })]
		rawPhotos.value = [rawPhotos.value[2]!]
		expect(state.activeDay.value).toBe(ALL_DAYS)
		expect(state.shownRoute.value).toEqual(FULL_ROUTE)
	})

	it('opens a single photo or cluster in display order, advances on hide, and honours canOpenPhotos', () => {
		let allowed = false
		const { state } = makeState(() => allowed)

		state.openPhoto('p1')
		expect(state.lightboxIndex.value).toBeNull()

		allowed = true
		state.openCluster(['p3', 'p1'])
		expect(state.lightboxPhotos.value.map((photo) => photo.id)).toEqual(['p1', 'p3'])
		expect(state.lightboxIndex.value).toBe(0)

		const next = state.nextPhotoAfter('p1')
		expect(next).toBe('p3')
		state.replaceLightboxPhoto('p1', next)
		expect(state.lightboxIndex.value).toBe(1)

		state.lightboxIndex.value = null
		expect(state.lightboxIndex.value).toBeNull()
		expect(state.lightboxPhotos.value.map((photo) => photo.id)).toEqual(['p1', 'p2', 'p3'])
	})
})
