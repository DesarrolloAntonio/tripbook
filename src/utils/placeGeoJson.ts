/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Feature, FeatureCollection, Point } from 'geojson'
import type { Category, PlaceStatus, PlaceSummary } from '../api/types.ts'

export interface PlaceFeatureProperties {
	id: string
	status: PlaceStatus
	category: Category
}

export type PlaceFeature = Feature<Point, PlaceFeatureProperties>

/** [west, south, east, north] */
export type Bounds = [number, number, number, number]

type LocatedPlace = PlaceSummary & { latitude: number, longitude: number }

export function hasCoordinates(place: PlaceSummary): place is LocatedPlace {
	return place.latitude !== null && place.longitude !== null
}

function toFeature(place: LocatedPlace): PlaceFeature {
	return {
		type: 'Feature',
		// GeoJSON order is longitude, latitude.
		geometry: { type: 'Point', coordinates: [place.longitude, place.latitude] },
		properties: { id: place.id, status: place.status, category: place.category },
	}
}

/** The places that have coordinates, as map features. */
export function placesToGeoJson(places: readonly PlaceSummary[]): FeatureCollection<Point, PlaceFeatureProperties> {
	return { type: 'FeatureCollection', features: places.filter(hasCoordinates).map(toFeature) }
}

/** A single point as a collection, e.g. the home. */
export function pointToGeoJson(point: { lat: number, lon: number } | undefined): FeatureCollection<Point> {
	const features: Feature<Point>[] = point === undefined
		? []
		: [{ type: 'Feature', geometry: { type: 'Point', coordinates: [point.lon, point.lat] }, properties: {} }]
	return { type: 'FeatureCollection', features }
}

/** The box around all located places; null when none has coordinates. */
export function placesBounds(places: readonly PlaceSummary[]): Bounds | null {
	const located = places.filter(hasCoordinates)
	if (located.length === 0) {
		return null
	}
	const longitudes = located.map((place) => place.longitude)
	const latitudes = located.map((place) => place.latitude)
	return [Math.min(...longitudes), Math.min(...latitudes), Math.max(...longitudes), Math.max(...latitudes)]
}
