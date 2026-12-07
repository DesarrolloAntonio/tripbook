/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Feature, FeatureCollection, LineString, Point } from 'geojson'
import type { TripsMapEntry, TripSummary } from '../api/types.ts'

import { isPlannedTrip } from '../models/tripsFilter.ts'

/** Saturated, distinct colours for trips drawn together on the overview map. */
export const TRIP_MAP_PALETTE = [
	'#0082c9',
	'#2d7b41',
	'#b54a00',
	'#7b1fa2',
	'#00796b',
	'#c9302c',
	'#a37200',
	'#b0175a',
] as const

export interface OverviewLineProps {
	tripId: string
	tripName: string
	color: string
	planned: boolean
}

export interface OverviewPointProps {
	tripId: string
	tripName: string
	stopName: string | null
	color: string
	planned: boolean
}

export interface OverviewMapData {
	lines: FeatureCollection<LineString, OverviewLineProps>
	points: FeatureCollection<Point, OverviewPointProps>
	bounds: [[number, number], [number, number]] | null
	tripCount: number
}

/** Stable palette colour per trip index. */
export function tripColor(index: number): string {
	return TRIP_MAP_PALETTE[index % TRIP_MAP_PALETTE.length] ?? TRIP_MAP_PALETTE[0]
}

/** Builds GeoJSON lines, stop points and bounding box for the currently visible trips. */
export function buildOverviewGeoJson(
	visibleTrips: readonly TripSummary[],
	entries: readonly TripsMapEntry[],
): OverviewMapData {
	const entryByTrip = new Map(entries.map((entry) => [entry.tripId, entry]))
	const lineFeatures: Array<Feature<LineString, OverviewLineProps>> = []
	const pointFeatures: Array<Feature<Point, OverviewPointProps>> = []

	let minLon = Infinity
	let minLat = Infinity
	let maxLon = -Infinity
	let maxLat = -Infinity
	let tripCount = 0

	visibleTrips.forEach((trip, index) => {
		const entry = entryByTrip.get(trip.id)
		if (entry === undefined || entry.points.length === 0) {
			return
		}
		tripCount++
		const color = tripColor(index)
		const planned = isPlannedTrip(trip)
		const coordinates: [number, number][] = []

		for (const point of entry.points) {
			coordinates.push([point.lon, point.lat])
			minLon = Math.min(minLon, point.lon)
			maxLon = Math.max(maxLon, point.lon)
			minLat = Math.min(minLat, point.lat)
			maxLat = Math.max(maxLat, point.lat)
			pointFeatures.push({
				type: 'Feature',
				geometry: { type: 'Point', coordinates: [point.lon, point.lat] },
				properties: {
					tripId: trip.id,
					tripName: trip.name,
					stopName: point.name,
					color,
					planned,
				},
			})
		}

		if (coordinates.length >= 2) {
			lineFeatures.push({
				type: 'Feature',
				geometry: { type: 'LineString', coordinates },
				properties: {
					tripId: trip.id,
					tripName: trip.name,
					color,
					planned,
				},
			})
		}
	})

	const bounds: [[number, number], [number, number]] | null = Number.isFinite(minLon)
		? [[minLon, minLat], [maxLon, maxLat]]
		: null

	return {
		lines: { type: 'FeatureCollection', features: lineFeatures },
		points: { type: 'FeatureCollection', features: pointFeatures },
		bounds,
		tripCount,
	}
}
