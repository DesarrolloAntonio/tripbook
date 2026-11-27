/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** A point on the map in degrees. */
export interface LatLon {
	lat: number
	lon: number
}

const MAX_LATITUDE = 90

const MAX_LONGITUDE = 180

/** Two decimal numbers separated by a comma, semicolon or spaces, as map sites copy them. */
const LAT_LON_PATTERN = /^\s*(-?\d+(?:\.\d+)?)\s*[,;\s]\s*(-?\d+(?:\.\d+)?)\s*$/

/** About a metre: enough to show and to type. */
const SHOWN_DECIMALS = 5

/** The point as "latitude, longitude", the way parseLatLon reads it. */
export function formatLatLon(point: LatLon): string {
	return `${point.lat.toFixed(SHOWN_DECIMALS)}, ${point.lon.toFixed(SHOWN_DECIMALS)}`
}

/** "48.8584, 2.2945" → the point, or null when the text is not a valid latitude and longitude. */
export function parseLatLon(text: string): LatLon | null {
	const match = LAT_LON_PATTERN.exec(text)
	if (match === null) {
		return null
	}
	const lat = Number(match[1])
	const lon = Number(match[2])
	return Math.abs(lat) <= MAX_LATITUDE && Math.abs(lon) <= MAX_LONGITUDE ? { lat, lon } : null
}

/** The mean Earth radius used by the haversine formula. */
const EARTH_RADIUS_METERS = 6_371_000

function radians(degrees: number): number {
	return degrees * Math.PI / 180
}

/** The great-circle distance between two points (haversine formula). */
export function distanceInMeters(from: LatLon, to: LatLon): number {
	const latitudeDelta = radians(to.lat - from.lat)
	const longitudeDelta = radians(to.lon - from.lon)
	const haversine = Math.sin(latitudeDelta / 2) ** 2
		+ Math.cos(radians(from.lat)) * Math.cos(radians(to.lat)) * Math.sin(longitudeDelta / 2) ** 2
	return 2 * EARTH_RADIUS_METERS * Math.asin(Math.sqrt(haversine))
}
