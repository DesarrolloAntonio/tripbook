/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { calendarDatesIn, dayDistanceSummary, daysWithStops, hasRoutablePoints, isRouteEstimated, legBetween, photoMoves, photosAsShown, previousStopOfDay, stopsOf, straightRoute, tripFigures } from '../../../src/models/tripStops.ts'
import { aPlace, aStop, aTripPhoto } from '../fixtures.ts'

const geysir = aStop({ id: 'geysir', name: 'Geysir' })
const gullfoss = aStop({ id: 'gullfoss' })

function photoAt(id: string, stopId: string | null, takenAt: string | null, latitude: number | null = null): ReturnType<typeof aTripPhoto> {
	return aTripPhoto({ id, stopId, takenAt, latitude, longitude: latitude === null ? null : -20 })
}

describe('stopsOf', () => {
	it('numbers the stops in the order they were first photographed, with their photos in order', () => {
		const late = photoAt('late', 'geysir', '2026-08-12T11:00:00')
		const early = photoAt('early', 'geysir', '2026-08-12T10:00:00')
		const before = photoAt('before', 'gullfoss', '2026-08-12T09:00:00')

		const stops = stopsOf([geysir, gullfoss], [late, early, before])

		expect(stops.map((stop) => [stop.number, stop.stop.id, stop.photos.map((photo) => photo.id)])).toEqual([
			[1, 'gullfoss', ['before']],
			[2, 'geysir', ['early', 'late']],
		])
	})

	it('is at its first visible located photo in chronological order', () => {
		const photos = [
			photoAt('b', 'geysir', '2026-08-12T10:05:00', 65),
			photoAt('a', 'geysir', '2026-08-12T10:00:00', 64),
			photoAt('c', 'geysir', '2026-08-12T10:10:00'),
		]

		expect(stopsOf([geysir], photos)[0]!.position).toEqual({ lat: 64, lon: -20 })
		expect(stopsOf([geysir], [photos[2]!])[0]!.position).toBeNull()
	})

	it('detects routable points across multiple stops or multiple located photos in one stop', () => {
		const onePhoto = stopsOf([geysir], [photoAt('a', 'geysir', '2026-08-12T10:00:00', 64)])
		const twoPhotos = stopsOf([geysir], [
			photoAt('a', 'geysir', '2026-08-12T10:00:00', 64),
			photoAt('b', 'geysir', '2026-08-12T10:05:00', 64.01),
		])
		expect(hasRoutablePoints(onePhoto)).toBe(false)
		expect(hasRoutablePoints(twoPhotos)).toBe(true)
	})

	it('leaves out the stops without visible photos', () => {
		const hidden = aTripPhoto({ id: 'hidden', stopId: 'geysir', takenAt: '2026-08-12T10:00:00', hidden: true })

		expect(stopsOf([geysir, gullfoss], [hidden])).toEqual([])
	})

	it('puts the stops without a dated photo last, and orders a tie by id', () => {
		const stops = stopsOf([gullfoss, geysir, aStop({ id: 'undated' })], [
			photoAt('u', 'undated', null),
			photoAt('b', 'gullfoss', '2026-08-12T10:00:00'),
			photoAt('a', 'geysir', '2026-08-12T10:00:00'),
		])

		expect(stops.map((stop) => stop.stop.id)).toEqual(['geysir', 'gullfoss', 'undated'])
	})

	it('keeps manual stops without photos, using their confirmed place coordinates and stop date', () => {
		const manual = aStop({ id: 'manual', name: 'Hallstatt', placeId: 'p1', match: 'confirmed', date: '2026-08-14' })
		const place = aPlace({ id: 'p1', latitude: 47.5622, longitude: 13.6493 })

		const stops = stopsOf([manual], [], [place])
		expect(stops).toEqual([{ stop: manual, number: 1, photos: [], position: { lat: 47.5622, lon: 13.6493 } }])
		expect(daysWithStops(stops, [])).toEqual([{ date: '2026-08-14', stops, loose: [] }])
		expect(tripFigures(stops, [], null)).toEqual({ days: 1, stops: 1, photos: 0, distanceM: null })
	})

	it('uses a stop own coordinates and sorts stops on the same day by manual position', () => {
		const second = aStop({ id: 'a-second', name: 'Innsbruck', date: '2026-08-14', latitude: 47.2692, longitude: 11.4041, position: 1 })
		const first = aStop({ id: 'z-first', name: 'Salzburg', date: '2026-08-14', latitude: 47.8095, longitude: 13.055, position: 0 })

		const stops = stopsOf([second, first], [])
		expect(stops.map((stop) => [stop.number, stop.stop.id, stop.position])).toEqual([
			[1, 'z-first', { lat: 47.8095, lon: 13.055 }],
			[2, 'a-second', { lat: 47.2692, lon: 11.4041 }],
		])
	})
})

describe('daysWithStops', () => {
	it('gives each day its stops and the photos that are in none', () => {
		const first = photoAt('first', 'geysir', '2026-08-12T10:00:00')
		const loose = photoAt('loose', null, '2026-08-12T12:00:00')
		const next = photoAt('next', 'gullfoss', '2026-08-13T10:00:00')
		const photos = [first, loose, next]
		const stops = stopsOf([geysir, gullfoss], photos)

		expect(daysWithStops(stops, photos)).toEqual([
			{ date: '2026-08-12', stops: [stops[0]], loose: [loose] },
			{ date: '2026-08-13', stops: [stops[1]], loose: [] },
		])
	})

	it('keeps a stop that goes past midnight whole in the day it began', () => {
		const photos = [photoAt('evening', 'geysir', '2026-08-12T23:50:00'), photoAt('night', 'geysir', '2026-08-13T00:10:00')]
		const stops = stopsOf([geysir], photos)

		expect(daysWithStops(stops, photos)).toEqual([{ date: '2026-08-12', stops, loose: [] }])
	})

	it('shows as loose the photos of a stop it does not know', () => {
		const orphan = photoAt('orphan', 'gone', '2026-08-12T10:00:00')

		expect(daysWithStops([], [orphan])).toEqual([{ date: '2026-08-12', stops: [], loose: [orphan] }])
	})

	it('scaffolds empty planned days from startDate through endDate', () => {
		const stop = aStop({ id: 's1', name: 'Day 2 stop', date: '2026-08-13' })
		const stops = stopsOf([stop], [])
		const days = daysWithStops(stops, [], { startDate: '2026-08-12', endDate: '2026-08-14' })

		expect(calendarDatesIn({ startDate: '2026-08-12', endDate: '2026-08-14' })).toEqual(['2026-08-12', '2026-08-13', '2026-08-14'])
		expect(days.map((day) => [day.date, day.stops.length])).toEqual([
			['2026-08-12', 0],
			['2026-08-13', 1],
			['2026-08-14', 0],
		])
		expect(tripFigures(stops, [], null, { startDate: '2026-08-12', endDate: '2026-08-14' }).days).toBe(3)
	})
})

describe('photosAsShown', () => {
	it('goes through each day: its stops first, then its loose photos', () => {
		const photos = [
			photoAt('loose', null, '2026-08-12T08:00:00'),
			photoAt('a', 'geysir', '2026-08-12T10:00:00'),
			photoAt('b', 'gullfoss', '2026-08-13T10:00:00'),
		]

		const shown = photosAsShown(daysWithStops(stopsOf([geysir, gullfoss], photos), photos))

		expect(shown.map((photo) => photo.id)).toEqual(['a', 'loose', 'b'])
	})
})

describe('photoMoves', () => {
	const first = photoAt('first', 'geysir', '2026-08-12T10:00:00')
	const second = photoAt('second', 'geysir', '2026-08-12T10:30:00')
	const later = photoAt('later', 'gullfoss', '2026-08-12T15:00:00')
	const between = photoAt('between', null, '2026-08-12T12:00:00')
	const early = photoAt('early', null, '2026-08-12T07:00:00')
	const undated = photoAt('undated', null, null)
	const stops = stopsOf([geysir, gullfoss], [first, second, later, between, early, undated])

	function moves(photo: typeof first): (string | null | undefined)[] {
		const found = photoMoves(stops, photo)
		return [found.splitOf, found.previous?.stop.id ?? null, found.next?.stop.id ?? null]
	}

	it('starts a new stop at any photo of a stop but its first', () => {
		expect(moves(first)).toEqual([null, null, 'gullfoss'])
		expect(moves(second)).toEqual(['geysir', null, 'gullfoss'])
		expect(moves(later)).toEqual([null, 'geysir', null])
	})

	it('offers a loose photo the stops begun before and after it was taken', () => {
		expect(moves(between)).toEqual([null, 'geysir', 'gullfoss'])
		expect(moves(early)).toEqual([null, null, 'geysir'])
		expect(moves(undated)).toEqual([null, null, null])
	})
})

describe('legBetween', () => {
	it('measures from the last photo of a stop to the first of the next, in a straight line', () => {
		const [from, to] = stopsOf([geysir, gullfoss], [
			photoAt('a', 'geysir', '2026-08-12T10:00:00', 64),
			photoAt('b', 'geysir', '2026-08-12T10:30:00', 64),
			photoAt('c', 'gullfoss', '2026-08-12T12:00:00', 65),
		])

		const leg = legBetween(from!, to!)

		expect(leg.seconds).toBe(5400)
		expect(leg.distanceM).toBeGreaterThan(111_000)
		expect(leg.distanceM).toBeLessThan(111_400)
	})

	it('knows no distance without both positions and no time without both times', () => {
		const [from, to] = stopsOf([geysir, gullfoss], [
			photoAt('a', 'geysir', '2026-08-12T10:00:00', 64),
			photoAt('b', 'gullfoss', null),
		])

		expect(legBetween(from!, to!)).toEqual({ distanceM: null, seconds: null })
	})

	it('takes no time when the photos of the two stops overlap', () => {
		const [from, to] = stopsOf([geysir, gullfoss], [
			photoAt('a', 'geysir', '2026-08-12T10:00:00'),
			photoAt('b', 'gullfoss', '2026-08-12T10:10:00'),
			photoAt('c', 'geysir', '2026-08-12T10:20:00'),
		])

		expect(legBetween(from!, to!).seconds).toBe(0)
	})
	it('uses OSRM road distance and estimated driving time for planned stops without photo timestamps', () => {
		const a = aStop({ id: 's1', name: 'Salzburg', date: '2026-08-12', latitude: 47.8095, longitude: 13.055, position: 0 })
		const b = aStop({ id: 's2', name: 'Innsbruck', date: '2026-08-12', latitude: 47.2692, longitude: 11.4041, position: 1 })
		const [from, to] = stopsOf([a, b], [])

		const leg = legBetween(from!, to!, { fromStopId: 's1', toStopId: 's2', kind: 'road', distanceM: 187_000, durationS: 7_200 })
		expect(leg).toEqual({ distanceM: 187_000, seconds: 7_200, estimated: true, mode: 'road' })
	})

	it('marks estimated walking legs as foot mode', () => {
		const a = aStop({ id: 's1', name: 'Cathedral', date: '2026-08-12', latitude: 37.3861, longitude: -5.9931, position: 0 })
		const b = aStop({ id: 's2', name: 'Alcazar', date: '2026-08-12', latitude: 37.3831, longitude: -5.9903, position: 1 })
		const [from, to] = stopsOf([a, b], [])

		const leg = legBetween(from!, to!, { fromStopId: 's1', toStopId: 's2', kind: 'foot', distanceM: 665, durationS: 540 })
		expect(leg).toEqual({ distanceM: 665, seconds: 540, estimated: true, mode: 'foot' })
	})
})

describe('straightRoute', () => {
	it('joins the stops that have a position with one straight line', () => {
		const photos = [
			photoAt('a', 'geysir', '2026-08-12T10:00:00', 64),
			photoAt('b', 'gullfoss', '2026-08-12T12:00:00', 65),
		]

		const route = straightRoute(stopsOf([geysir, gullfoss], photos))

		expect(route.segments).toEqual([{ kind: 'straight', coordinates: [[-20, 64], [-20, 65]] }])
		expect(route.distanceM).toBeGreaterThan(111_000)
		expect(route.distanceM).toBeLessThan(111_400)
	})

	it('is empty with fewer than two located stops', () => {
		const photos = [photoAt('a', 'geysir', '2026-08-12T10:00:00', 64), photoAt('b', 'gullfoss', '2026-08-12T12:00:00')]

		expect(straightRoute(stopsOf([geysir, gullfoss], photos))).toEqual({ distanceM: 0, segments: [], legs: [] })
	})
})

describe('tripFigures', () => {
	const photos = [
		photoAt('a', 'geysir', '2026-08-12T10:00:00', 64),
		photoAt('b', 'gullfoss', '2026-08-13T12:00:00', 65),
		photoAt('undated', null, null),
		aTripPhoto({ id: 'hidden', takenAt: '2026-08-14T10:00:00', hidden: true }),
	]
	const stops = stopsOf([geysir, gullfoss], photos)

	it('counts the days, stops and visible photos, and takes the distance of the route', () => {
		expect(tripFigures(stops, photos, { distanceM: 150_000, segments: [], legs: [] })).toEqual({ days: 2, stops: 2, photos: 3, distanceM: 150_000 })
	})

	it('measures straight legs while the route is not known', () => {
		expect(tripFigures(stops, photos, null).distanceM).toBe(straightRoute(stops).distanceM)
	})

	it('has no distance with fewer than two located stops', () => {
		expect(tripFigures(stops.slice(0, 1), photos, { distanceM: 0, segments: [], legs: [] }).distanceM).toBeNull()
	})
})

describe('dayDistanceSummary', () => {
	const photos = [
		photoAt('a', 'geysir', '2026-08-12T10:00:00', 64),
		photoAt('b', 'gullfoss', '2026-08-13T12:00:00', 65),
		photoAt('c', 'vik', '2026-08-13T16:00:00', 65.5),
	]
	const vik = aStop({ id: 'vik', name: 'Vik' })
	const stops = stopsOf([geysir, gullfoss, vik], photos)
	const days = daysWithStops(stops, photos)

	it('adds the inter-day arrival transfer to the arriving day so daily totals match the trip total', () => {
		expect(previousStopOfDay(stops, days[0])).toBeNull()
		expect(previousStopOfDay(stops, days[1])?.stop.id).toBe('geysir')

		const fullRoute = {
			distanceM: 210_000,
			segments: [{ kind: 'road' as const, coordinates: [[-20, 64] as [number, number], [-20, 65] as [number, number], [-20, 65.5] as [number, number]] }],
			legs: [
				{ fromStopId: 'geysir', toStopId: 'gullfoss', kind: 'road' as const, distanceM: 140_000, durationS: 7_200 },
				{ fromStopId: 'gullfoss', toStopId: 'vik', kind: 'road' as const, distanceM: 70_000, durationS: 3_600 },
			],
		}
		const day2Route = {
			distanceM: 70_000,
			segments: [{ kind: 'road' as const, coordinates: [[-20, 65] as [number, number], [-20, 65.5] as [number, number]] }],
			legs: [{ fromStopId: 'gullfoss', toStopId: 'vik', kind: 'road' as const, distanceM: 70_000, durationS: 3_600 }],
		}

		expect(dayDistanceSummary(stops, days[1], fullRoute, day2Route)).toEqual({ distanceM: 210_000, estimated: false })
	})

	it('keeps distance marked estimated while either the full route or the day route is pending or straight-line', () => {
		const day2Route = {
			distanceM: 70_000,
			segments: [{ kind: 'road' as const, coordinates: [[-20, 65] as [number, number], [-20, 65.5] as [number, number]] }],
			legs: [{ fromStopId: 'gullfoss', toStopId: 'vik', kind: 'road' as const, distanceM: 70_000, durationS: 3_600 }],
		}
		const straightDay2 = {
			distanceM: 56_000,
			segments: [{ kind: 'straight' as const, coordinates: [[-20, 65] as [number, number], [-20, 65.5] as [number, number]] }],
			legs: [],
		}

		expect(dayDistanceSummary(stops, days[1], null, day2Route).estimated).toBe(true)
		expect(dayDistanceSummary(stops, days[1], { distanceM: 210_000, segments: [{ kind: 'road', coordinates: [] }], legs: [{ fromStopId: 'geysir', toStopId: 'gullfoss', kind: 'road', distanceM: 140_000, durationS: 7_200 }] }, undefined).estimated).toBe(true)
		expect(isRouteEstimated(straightDay2)).toBe(true)
		expect(isRouteEstimated(day2Route)).toBe(false)
	})
})
