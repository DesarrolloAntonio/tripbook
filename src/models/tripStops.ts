/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Place, Stop, TripPhoto, TripRoute } from '../api/types.ts'
import type { LatLon } from '../utils/geo.ts'

import { distanceInMeters } from '../utils/geo.ts'
import { dayOf, groupByDay, inOrderTaken } from './trip.ts'

/** A stop as the trip shows it: where and when it was is read from its visible photos. */
export interface TripStop {
	stop: Stop
	/** Its place among the stops of the trip, from 1. */
	number: number
	/** Its visible photos, in the order they were taken. */
	photos: TripPhoto[]
	/** The middle of its photos that have a position; null when none has. */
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

const MS_PER_SECOND = 1000

function mean(values: number[]): number {
	return values.reduce((sum, value) => sum + value, 0) / values.length
}

function middle(photos: TripPhoto[]): LatLon | null {
	const located = photos.filter((photo) => photo.latitude !== null && photo.longitude !== null)
	if (located.length === 0) {
		return null
	}
	return { lat: mean(located.map((photo) => photo.latitude!)), lon: mean(located.map((photo) => photo.longitude!)) }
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
	)
}

function stopTime(stop: Omit<TripStop, 'number'>): string | null {
	return stop.photos[0]?.takenAt ?? (stop.stop.date === null ? null : `${stop.stop.date}T00:00:00`)
}

function stopDay(stop: TripStop): string | null {
	return stop.photos[0] === undefined ? stop.stop.date : dayOf(stop.photos[0])
}

/** Earlier first photo (or stop date) first, undated stops last; the id settles a tie. */
function byFirstPhoto(a: Omit<TripStop, 'number'>, b: Omit<TripStop, 'number'>): number {
	const first = stopTime(a)
	const other = stopTime(b)
	if (first === other) {
		return a.stop.id.localeCompare(b.stop.id)
	}
	if (first === null || other === null) {
		return first === null ? 1 : -1
	}
	return first.localeCompare(other)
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
			return { stop, photos: ownPhotos, position: middle(ownPhotos) ?? placePosition(stop, placesById) }
		})
		.sort(byFirstPhoto)
		.map((stop, index) => ({ ...stop, number: index + 1 }))
}

/**
 * The days of the trip with something to show. A stop goes whole to the day of its first photo
 * (or its own date when it has no photos); the photos of a day that are in none of the stops are its loose ones.
 */
export function daysWithStops(stops: TripStop[], photos: TripPhoto[]): StopDay[] {
	const shownStops = new Set(stops.map((stop) => stop.stop.id))
	const photoDays = new Map(groupByDay(photos).map((day) => [day.date, day.photos]))
	const allDates = new Set<string | null>([...photoDays.keys(), ...stops.map(stopDay)])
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
		.filter((day) => day.stops.length > 0 || day.loose.length > 0)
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

export function photoMoves(stops: TripStop[], photo: TripPhoto): PhotoMoves {
	const index = stops.findIndex((stop) => stop.stop.id === photo.stopId)
	const own = stops[index]
	if (own !== undefined) {
		return {
			splitOf: own.photos[0]?.id === photo.id ? null : own.stop.id,
			previous: stops[index - 1] ?? null,
			next: stops[index + 1] ?? null,
		}
	}
	return { splitOf: null, ...(photo.takenAt === null ? { previous: null, next: null } : aroundLoose(stops, photo.takenAt)) }
}

/** The way from one stop to the next one: what there is between leaving the first and arriving at the second. */
export interface StopLeg {
	/** In a straight line; null when one of the two has no position. */
	distanceM: number | null
	/** From the last photo of the first to the first photo of the second; null when a time is missing. */
	seconds: number | null
}

function secondsBetween(from: string | null | undefined, to: string | null | undefined): number | null {
	if (from === null || from === undefined || to === null || to === undefined) {
		return null
	}
	return Math.max(0, Math.round((Date.parse(`${to}Z`) - Date.parse(`${from}Z`)) / MS_PER_SECOND))
}

export function legBetween(from: TripStop, to: TripStop): StopLeg {
	const lastDated = from.photos.findLast((photo) => photo.takenAt !== null)
	return {
		distanceM: from.position === null || to.position === null ? null : Math.round(distanceInMeters(from.position, to.position)),
		seconds: secondsBetween(lastDated?.takenAt, to.photos[0]?.takenAt),
	}
}

function positions(stops: TripStop[]): LatLon[] {
	return stops.map((stop) => stop.position).filter((position) => position !== null)
}

/** The stops joined by straight legs: what is drawn until the route by road is known. */
export function straightRoute(stops: TripStop[]): TripRoute {
	const points = positions(stops)
	if (points.length < 2) {
		return { distanceM: 0, segments: [] }
	}
	const distance = points.slice(1).reduce((sum, point, index) => sum + distanceInMeters(points[index]!, point), 0)
	return {
		distanceM: Math.round(distance),
		segments: [{ kind: 'straight', coordinates: points.map((point) => [point.lon, point.lat]) }],
	}
}

/** The trip in numbers; the distance is the one of `route`, or in straight legs while there is none. */
export function tripFigures(stops: TripStop[], photos: TripPhoto[], route: TripRoute | null): TripFigures {
	const datedDays = daysWithStops(stops, photos).filter((day) => day.date !== null).length
	return {
		days: datedDays,
		stops: stops.length,
		photos: inOrderTaken(photos).length,
		distanceM: positions(stops).length < 2 ? null : (route ?? straightRoute(stops)).distanceM,
	}
}
