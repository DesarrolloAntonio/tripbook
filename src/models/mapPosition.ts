/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { LocationQuery } from 'vue-router'

/** Where the map looks. */
export interface MapPosition {
	lat: number
	lon: number
	zoom: number
}

/** The URL keys of a position (`zoom` is `z`). */
export type MapPositionQuery = Record<'lat' | 'lon' | 'z', string>

/** localStorage key of the last position, used when the URL has none. */
export const MAP_POSITION_STORAGE_KEY = 'tripbook.map'

export const MAX_ZOOM = 22

/** Close enough to recognize the surroundings of a place. */
export const PLACE_ZOOM = 12

const COORDINATE_DECIMALS = 5

const ZOOM_DECIMALS = 2

function withinBounds(position: MapPosition): boolean {
	return Math.abs(position.lat) <= 90 && Math.abs(position.lon) <= 180 && position.zoom >= 0 && position.zoom <= MAX_ZOOM
}

function toPosition(lat: unknown, lon: unknown, zoom: unknown): MapPosition | null {
	// Number('') and Number(null) are 0: only real numbers and numeric strings count.
	const isNumeric = (value: unknown) => (typeof value === 'number' || (typeof value === 'string' && value.trim() !== '')) && Number.isFinite(Number(value))
	if (![lat, lon, zoom].every(isNumeric)) {
		return null
	}
	const position = { lat: Number(lat), lon: Number(lon), zoom: Number(zoom) }
	return withinBounds(position) ? position : null
}

export function parseMapPositionQuery(query: LocationQuery): MapPosition | null {
	return toPosition(query.lat, query.lon, query.z)
}

export function toMapPositionQuery(position: MapPosition): MapPositionQuery {
	return {
		lat: position.lat.toFixed(COORDINATE_DECIMALS),
		lon: position.lon.toFixed(COORDINATE_DECIMALS),
		z: position.zoom.toFixed(ZOOM_DECIMALS),
	}
}

/** Whether both are the same view as far as the URL tells them apart. */
export function isSameMapPosition(a: MapPosition, b: MapPosition): boolean {
	const [first, second] = [toMapPositionQuery(a), toMapPositionQuery(b)]
	return first.lat === second.lat && first.lon === second.lon && first.z === second.z
}

/** The position saved in localStorage; null when there is none or it is not a valid position. */
export function parseStoredPosition(stored: string | null): MapPosition | null {
	if (stored === null) {
		return null
	}
	let value: unknown
	try {
		value = JSON.parse(stored)
	} catch {
		// Hand-edited or truncated storage: behave as if nothing was saved.
		return null
	}
	if (typeof value !== 'object' || value === null) {
		return null
	}
	const { lat, lon, zoom } = value as Record<string, unknown>
	return toPosition(lat, lon, zoom)
}

/** The URL wins over the saved position; null means "fit the places". */
export function initialMapPosition(query: LocationQuery, stored: string | null): MapPosition | null {
	return parseMapPositionQuery(query) ?? parseStoredPosition(stored)
}
