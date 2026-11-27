/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** A point on the map in degrees. */
export interface LatLon {
	lat: number
	lon: number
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
