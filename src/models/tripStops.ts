/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Place, RouteLeg, Stop, TripPhoto, TripRoute } from '../api/types.ts'
import type { LatLon } from '../utils/geo.ts'

import { distanceInMeters } from '../utils/geo.ts'
import { dayOf, groupByDay, inOrderTaken } from './trip.ts'

/** A stop as the trip shows it: where and when it was is read from its visible photos or planned fields. */
export interface TripStop {
	stop: Stop
	/** Its place among the stops of the trip, from 1. */
	number: number
	/** Its visible photos, in the order they were taken. */
	photos: TripPhoto[]
	/** The first located photo of the stop, its own coordinates, or its confirmed place; null when none. */
	position: LatLon | null
}

/** One local date of a trip: its stops, and the photos of that date that are in no stop. */
export interface StopDay {
	date: string | null
	stops: TripStop[]
	loose: TripPhoto[]
}

export interface TripFigures {
	days: number
	stops: number
	photos: number
	/** Null when fewer than two stops have a position. */
	distanceM: number | null
}

export interface PlannedDateRange {
	startDate?: string | null
	endDate?: string | null
}

const MS_PER_SECOND = 1000
const MS_PER_DAY = 86_400_000
const MAX_PLANNED_DAYS = 366
const FLIGHT_METRES = 500_000

function firstLocated(photos: TripPhoto[]): LatLon | null {
	const first = photos.find((photo) => photo.latitude !== null && photo.longitude !== null)
	return first === undefined ? null : { lat: first.latitude!, lon: first.longitude! }
}

function photosByStop(photos: TripPhoto[]): Map<string, TripPhoto[]> {
	const byStop = new Map<string, TripPhoto[]>()
	for (const photo of inOrderTaken(photos)) {
		if (photo.stopId !== null) {
			byStop.set(photo.stopId, [...byStop.get(photo.stopId) ?? [], photo])
		}
	}
	return byStop
}

function ownPosition(stop: Stop): LatLon | null {
	return stop.latitude !== null && stop.longitude !== null
		? { lat: stop.latitude, lon: stop.longitude }
		: null
}

function placePosition(stop: Stop, placesById: Map<string, Place>): LatLon | null {
	if (stop.match !== 'confirmed' || stop.placeId === null) {
		return null
	}
	const place = placesById.get(stop.placeId)
	return place !== undefined && place.latitude !== null && place.longitude !== null
		? { lat: place.latitude, lon: place.longitude }
		: null
}

function isManualStop(stop: Stop, anyPhotoStopIds: Set<string>): boolean {
	return !anyPhotoStopIds.has(stop.id) && (
		stop.match === 'confirmed'
		|| stop.name !== null
		|| stop.date !== null
		|| stop.note !== null
		|| stop.latitude !== null
	)
}

function stopDay(stop: Omit<TripStop, 'number'>): string | null {
	return stop.photos[0] === undefined ? stop.stop.date : (dayOf(stop.photos[0]) ?? stop.stop.date)
}

function compareNullable<T extends string | number>(a: T | null, b: T | null): number {
	if (a === b) {
		return 0
	}
	if (a === null) {
		return 1
	}
	if (b === null) {
		return -1
	}
	return typeof a === 'number' ? a - (b as number) : a.localeCompare(b as string)
}

/** Earlier day first (undated last), then manual `position` within the day, then first photo time, then id. */
function byVisitOrder(a: Omit<TripStop, 'number'>, b: Omit<TripStop, 'number'>): number {
	return compareNullable(stopDay(a), stopDay(b))
		|| compareNullable(a.stop.position, b.stop.position)
		|| compareNullable(a.photos[0]?.takenAt ?? null, b.photos[0]?.takenAt ?? null)
		|| a.stop.id.localeCompare(b.stop.id)
}

/** The stops that have visible photos (or were built by hand), numbered in the order they were visited. */
export function stopsOf(stops: Stop[], photos: TripPhoto[], places: readonly Place[] = []): TripStop[] {
	const byStop = photosByStop(photos)
	const anyPhotoStopIds = new Set(photos.map((photo) => photo.stopId).filter((id): id is string => id !== null))
	const placesById = new Map(places.map((place) => [place.id, place]))
	return stops
		.filter((stop) => byStop.has(stop.id) || isManualStop(stop, anyPhotoStopIds))
		.map((stop) => {
			const ownPhotos = byStop.get(stop.id) ?? []
			return { stop, photos: ownPhotos, position: firstLocated(ownPhotos) ?? ownPosition(stop) ?? placePosition(stop, placesById) }
		})
		.sort(byVisitOrder)
		.map((stop, index) => ({ ...stop, number: index + 1 }))
}

/** Every ISO calendar date in `startDate..endDate` (inclusive, capped at 366 days). */
export function calendarDatesIn(range?: PlannedDateRange | null): string[] {
	const start = range?.startDate ?? null
	const end = range?.endDate ?? null
	if (start === null && end === null) {
		return []
	}
	if (start === null) {
		return [end!]
	}
	if (end === null || end < start) {
		return [start]
	}
	const startMs = Date.parse(`${start}T00:00:00Z`)
	const endMs = Date.parse(`${end}T00:00:00Z`)
	if (Number.isNaN(startMs) || Number.isNaN(endMs)) {
		return []
	}
	const count = Math.min(Math.floor((endMs - startMs) / MS_PER_DAY) + 1, MAX_PLANNED_DAYS)
	return Array.from({ length: count }, (_, index) => new Date(startMs + index * MS_PER_DAY).toISOString().slice(0, 10))
}

/**
 * The days of the trip: every planned date in `range` plus any day with stops or photos.
 * A stop goes whole to the day of its first photo (or its own date when it has no photos);
 * the photos of a day that are in none of the stops are its loose ones.
 */
export function daysWithStops(stops: TripStop[], photos: TripPhoto[], range?: PlannedDateRange | null): StopDay[] {
	const shownStops = new Set(stops.map((stop) => stop.stop.id))
	const photoDays = new Map(groupByDay(photos).map((day) => [day.date, day.photos]))
	const plannedDates = new Set(calendarDatesIn(range))
	const allDates = new Set<string | null>([...plannedDates, ...photoDays.keys(), ...stops.map(stopDay)])
	const orderedDates: Array<string | null> = [
		...[...allDates].filter((date): date is string => date !== null).sort((a, b) => a.localeCompare(b)),
		...(allDates.has(null) ? [null] : []),
	]
	return orderedDates
		.map((date) => ({
			date,
			stops: stops.filter((stop) => stopDay(stop) === date),
			loose: (photoDays.get(date) ?? []).filter((photo) => photo.stopId === null || !shownStops.has(photo.stopId)),
		}))
		.filter((day) => day.stops.length > 0 || day.loose.length > 0 || (day.date !== null && plannedDates.has(day.date)))
}

/** The photos in the order the days show them: each stop of a day, then its loose photos. */
export function photosAsShown(days: StopDay[]): TripPhoto[] {
	return days.flatMap((day) => [...day.stops.flatMap((stop) => stop.photos), ...day.loose])
}

/** What can be done with a photo: start a stop at it, or give it to the stop before or after. */
export interface PhotoMoves {
	/** The stop that a new one can be started in at this photo; null for its first photo and for a loose one. */
	splitOf: string | null
	previous: TripStop | null
	next: TripStop | null
}

function startsBy(stop: TripStop, takenAt: string): boolean {
	const first = stop.photos[0]?.takenAt
	return first !== null && first !== undefined && first <= takenAt
}

/** A loose photo is between the last stop begun before it was taken and the one begun after. */
function aroundLoose(stops: TripStop[], takenAt: string): Pick<PhotoMoves, 'previous' | 'next'> {
	return {
		previous: stops.findLast((stop) => startsBy(stop, takenAt)) ?? null,
		next: stops.find((stop) => stop.photos[0]?.takenAt !== null && stop.photos[0]?.takenAt !== undefined && !startsBy(stop, takenAt)) ?? null,
	}
}

export function photoMoves(stops: TripStop[], photo: { id: string, stopId?: string | null, takenAt?: string | null }): PhotoMoves {
	const index = stops.findIndex((stop) => stop.stop.id === photo.stopId)
	const own = stops[index]
	if (own !== undefined) {
		return {
			splitOf: own.photos[0]?.id === photo.id ? null : own.stop.id,
			previous: stops[index - 1] ?? null,
			next: stops[index + 1] ?? null,
		}
	}
	return { splitOf: null, ...(photo.takenAt === null || photo.takenAt === undefined ? { previous: null, next: null } : aroundLoose(stops, photo.takenAt)) }
}

/** The way from one stop to the next one: what there is between leaving the first and arriving at the second. */
export interface StopLeg {
	/** Routed distance when the route gave a leg, else straight line; null when a position is missing. */
	distanceM: number | null
	/** True when `distanceM` is a straight-line fallback rather than a routed OSRM leg. */
	distanceEstimated?: boolean
	/** Lived time between photos, or estimated travel time from OSRM when photo times are absent. */
	seconds: number | null
	/** True when `seconds` is an OSRM estimate rather than photo timestamps. */
	estimated?: boolean
	/** Travel mode of an estimated leg (`foot` for nearby stops, `road` for driving). */
	mode?: 'road' | 'foot'
}

function secondsBetween(from: string | null | undefined, to: string | null | undefined): number | null {
	if (from === null || from === undefined || to === null || to === undefined) {
		return null
	}
	return Math.max(0, Math.round((Date.parse(`${to}Z`) - Date.parse(`${from}Z`)) / MS_PER_SECOND))
}

/** Looks up the OSRM leg joining two consecutive stops, if the route has one. */
export function routeLegBetween(route: TripRoute | null | undefined, fromStopId: string, toStopId: string): RouteLeg | null {
	return route?.legs?.find((leg) => leg.fromStopId === fromStopId && leg.toStopId === toStopId) ?? null
}

export function legBetween(from: TripStop, to: TripStop, routeLeg?: RouteLeg | null): StopLeg {
	const lastDated = from.photos.findLast((photo) => photo.takenAt !== null)
	const livedSeconds = secondsBetween(lastDated?.takenAt, to.photos[0]?.takenAt)
	const matchedLeg = routeLeg && routeLeg.fromStopId === from.stop.id && routeLeg.toStopId === to.stop.id ? routeLeg : null
	const distanceM = matchedLeg !== null
		? matchedLeg.distanceM
		: (from.position === null || to.position === null ? null : Math.round(distanceInMeters(from.position, to.position)))
	const isStraightFallback = matchedLeg === null
		|| (matchedLeg.kind === 'straight' && matchedLeg.distanceM <= FLIGHT_METRES)
	const distanceEstimated = isStraightFallback && distanceM !== null ? true : undefined
	if (livedSeconds !== null) {
		return distanceEstimated ? { distanceM, distanceEstimated, seconds: livedSeconds } : { distanceM, seconds: livedSeconds }
	}
	if (matchedLeg !== null && matchedLeg.durationS !== null) {
		return distanceEstimated
			? { distanceM, distanceEstimated, seconds: matchedLeg.durationS, estimated: true, mode: matchedLeg.kind === 'foot' ? 'foot' : 'road' }
			: { distanceM, seconds: matchedLeg.durationS, estimated: true, mode: matchedLeg.kind === 'foot' ? 'foot' : 'road' }
	}
	return distanceEstimated ? { distanceM, distanceEstimated, seconds: null } : { distanceM, seconds: null }
}

function positions(stops: TripStop[]): LatLon[] {
	return stops.map((stop) => stop.position).filter((position) => position !== null)
}

/** The stops joined by straight legs: what is drawn until the route by road is known. */
export function straightRoute(stops: TripStop[]): TripRoute {
	const points = positions(stops)
	if (points.length < 2) {
		return { distanceM: 0, segments: [], legs: [] }
	}
	const distance = points.slice(1).reduce((sum, point, index) => sum + distanceInMeters(points[index]!, point), 0)
	return {
		distanceM: Math.round(distance),
		segments: [{ kind: 'straight', coordinates: points.map((point) => [point.lon, point.lat]) }],
		legs: [],
	}
}

/** Whether the given stops have at least two located waypoints (stops or photos within them). */
export function hasRoutablePoints(stops: TripStop[]): boolean {
	let count = 0
	for (const stop of stops) {
		const locatedPhotos = stop.photos.filter((photo) => photo.latitude !== null && photo.longitude !== null).length
		if (locatedPhotos > 0) {
			count += locatedPhotos
		} else if (stop.position !== null) {
			count += 1
		}
		if (count >= 2) {
			return true
		}
	}
	return false
}

/** True when the route is missing or contains only non-flight straight-line fallback segments. */
export function isRouteEstimated(route: TripRoute | null): boolean {
	if (route === null) {
		return true
	}
	return route.distanceM > 0
		&& route.distanceM <= FLIGHT_METRES
		&& route.segments.length > 0
		&& route.segments.every((segment) => segment.kind === 'straight')
}

/** The last stop of the trip visited before `day`'s first stop, or null on the first day / empty day. */
export function previousStopOfDay(allStops: readonly TripStop[], day: StopDay | undefined): TripStop | null {
	const first = day?.stops[0]
	if (first === undefined) {
		return null
	}
	const index = allStops.findIndex((candidate) => candidate.stop.id === first.stop.id)
	return index > 0 ? allStops[index - 1]! : null
}

/**
 * Total distance for a single filtered day: the arrival transfer from the previous day's last stop
 * (taken from `fullRoute`, or straight line until loaded) plus the intra-day route distance.
 */
export function dayDistanceSummary(
	allStops: readonly TripStop[],
	day: StopDay | undefined,
	fullRoute: TripRoute | null,
	dayRoute: TripRoute | undefined,
): { distanceM: number | null, estimated: boolean } {
	if (day === undefined) {
		return { distanceM: null, estimated: false }
	}
	const prev = previousStopOfDay(allStops, day)
	const first = day.stops[0]
	let transferDistanceM: number | null = null
	let transferEstimated = false
	if (prev !== null && first !== undefined) {
		const transferLeg = legBetween(prev, first, routeLegBetween(fullRoute, prev.stop.id, first.stop.id))
		if (transferLeg.distanceM !== null) {
			transferDistanceM = transferLeg.distanceM
			transferEstimated = fullRoute === null || transferLeg.distanceEstimated === true
		}
	}

	let intraDistanceM: number | null = null
	let intraEstimated = false
	if (hasRoutablePoints(day.stops)) {
		if (dayRoute !== undefined) {
			intraDistanceM = dayRoute.distanceM
			intraEstimated = isRouteEstimated(dayRoute)
		} else {
			intraDistanceM = straightRoute(day.stops).distanceM
			intraEstimated = true
		}
	}

	if (transferDistanceM === null && intraDistanceM === null) {
		return { distanceM: null, estimated: false }
	}
	return {
		distanceM: (transferDistanceM ?? 0) + (intraDistanceM ?? 0),
		estimated: transferEstimated || intraEstimated,
	}
}

/** The trip in numbers; the distance is the one of `route`, or in straight legs while there is none. */
export function tripFigures(stops: TripStop[], photos: TripPhoto[], route: TripRoute | null, range?: PlannedDateRange | null): TripFigures {
	const datedDays = daysWithStops(stops, photos, range).filter((day) => day.date !== null).length
	const hasRouteDistance = route !== null && route.distanceM > 0
	return {
		days: datedDays,
		stops: stops.length,
		photos: inOrderTaken(photos).length,
		distanceM: hasRouteDistance
			? route.distanceM
			: (positions(stops).length < 2 ? null : (route ?? straightRoute(stops)).distanceM),
	}
}
