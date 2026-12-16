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
	active: boolean
}

export interface OverviewPointProps {
	tripId: string
	tripName: string
	stopName: string | null
	color: string
	planned: boolean
	active: boolean
}

export interface OverviewMapOptions {
	/** When set, active trips use `activeColor` (and set `bounds`) while others render muted in `mutedColor`. */
	activeIds?: ReadonlySet<string>
	activeColor?: string
	mutedColor?: string
}

export interface OverviewMapData {
	lines: FeatureCollection<LineString, OverviewLineProps>
	points: FeatureCollection<Point, OverviewPointProps>
	bounds: [[number, number], [number, number]] | null
	tripCount: number
	hasPlanned: boolean
}

/** Stable palette colour per trip index. */
export function tripColor(index: number): string {
	return TRIP_MAP_PALETTE[index % TRIP_MAP_PALETTE.length] ?? TRIP_MAP_PALETTE[0]
}

/** Builds GeoJSON lines, stop points and bounding box for the currently visible trips. */
export function buildOverviewGeoJson(
	visibleTrips: readonly TripSummary[],
	entries: readonly TripsMapEntry[],
	options?: OverviewMapOptions,
): OverviewMapData {
	const entryByTrip = new Map(entries.map((entry) => [entry.tripId, entry]))
	const mutedLines: Array<Feature<LineString, OverviewLineProps>> = []
	const activeLines: Array<Feature<LineString, OverviewLineProps>> = []
	const mutedPoints: Array<Feature<Point, OverviewPointProps>> = []
	const activePoints: Array<Feature<Point, OverviewPointProps>> = []

	let allMinLon = Infinity
	let allMinLat = Infinity
	let allMaxLon = -Infinity
	let allMaxLat = -Infinity
	let activeMinLon = Infinity
	let activeMinLat = Infinity
	let activeMaxLon = -Infinity
	let activeMaxLat = -Infinity
	let tripCount = 0
	let hasPlanned = false

	const highlightMode = options?.activeIds !== undefined
	const activeColor = options?.activeColor ?? TRIP_MAP_PALETTE[0]
	const mutedColor = options?.mutedColor ?? '#9ca3af'

	visibleTrips.forEach((trip, index) => {
		const entry = entryByTrip.get(trip.id)
		if (entry === undefined || entry.points.length === 0) {
			return
		}
		tripCount++
		const active = highlightMode ? options.activeIds!.has(trip.id) : true
		const color = highlightMode ? (active ? activeColor : mutedColor) : tripColor(index)
		const planned = isPlannedTrip(trip)
		if (planned) {
			hasPlanned = true
		}
		const coordinates: [number, number][] = []
		const targetPoints = active ? activePoints : mutedPoints
		const targetLines = active ? activeLines : mutedLines

		for (const point of entry.points) {
			coordinates.push([point.lon, point.lat])
			allMinLon = Math.min(allMinLon, point.lon)
			allMaxLon = Math.max(allMaxLon, point.lon)
			allMinLat = Math.min(allMinLat, point.lat)
			allMaxLat = Math.max(allMaxLat, point.lat)
			if (active) {
				activeMinLon = Math.min(activeMinLon, point.lon)
				activeMaxLon = Math.max(activeMaxLon, point.lon)
				activeMinLat = Math.min(activeMinLat, point.lat)
				activeMaxLat = Math.max(activeMaxLat, point.lat)
			}
			targetPoints.push({
				type: 'Feature',
				geometry: { type: 'Point', coordinates: [point.lon, point.lat] },
				properties: {
					tripId: trip.id,
					tripName: trip.name,
					stopName: point.name,
					color,
					planned,
					active,
				},
			})
		}

		if (coordinates.length >= 2) {
			targetLines.push({
				type: 'Feature',
				geometry: { type: 'LineString', coordinates },
				properties: {
					tripId: trip.id,
					tripName: trip.name,
					color,
					planned,
					active,
				},
			})
		}
	})

	const useActiveBounds = Number.isFinite(activeMinLon)
	const bounds: [[number, number], [number, number]] | null = useActiveBounds
		? [[activeMinLon, activeMinLat], [activeMaxLon, activeMaxLat]]
		: (Number.isFinite(allMinLon) ? [[allMinLon, allMinLat], [allMaxLon, allMaxLat]] : null)

	return {
		// Draw muted trips first so active trips always sit cleanly on top.
		lines: { type: 'FeatureCollection', features: [...mutedLines, ...activeLines] },
		points: { type: 'FeatureCollection', features: [...mutedPoints, ...activePoints] },
		bounds,
		tripCount,
		hasPlanned,
	}
}
