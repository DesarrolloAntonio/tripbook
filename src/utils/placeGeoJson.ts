/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Feature, FeatureCollection, Point } from 'geojson'
import type { CategoryKey, Place, PlaceStatus } from '../api/types.ts'
import type { CategoryLook } from '../models/category.ts'

export interface PlaceFeatureProperties {
	id: string
	status: PlaceStatus
	/** The marker icon (CategoryLook.markerImage). */
	image: string
	/** The marker color key of a custom category; absent for a built-in one (colored by status). */
	color?: string
}

/** How the category of a place is drawn (the categories store's lookOf). */
export type LookOf = (category: CategoryKey) => Pick<CategoryLook, 'markerImage' | 'color'>

export type PlaceFeature = Feature<Point, PlaceFeatureProperties>

/** [west, south, east, north] */
export type Bounds = [number, number, number, number]

export type LocatedPlace = Place & { latitude: number, longitude: number }

export function hasCoordinates(place: Place): place is LocatedPlace {
	return place.latitude !== null && place.longitude !== null
}

function toFeature(place: LocatedPlace, lookOf: LookOf): PlaceFeature {
	const { markerImage, color } = lookOf(place.category)
	return {
		type: 'Feature',
		// GeoJSON order is longitude, latitude.
		geometry: { type: 'Point', coordinates: [place.longitude, place.latitude] },
		properties: { id: place.id, status: place.status, image: markerImage, ...(color === null ? {} : { color }) },
	}
}

/** The places that have coordinates, as map features. */
export function placesToGeoJson(places: readonly Place[], lookOf: LookOf): FeatureCollection<Point, PlaceFeatureProperties> {
	return { type: 'FeatureCollection', features: places.filter(hasCoordinates).map((place) => toFeature(place, lookOf)) }
}

/** A single point as a collection, e.g. the home. */
export function pointToGeoJson(point: { lat: number, lon: number } | undefined): FeatureCollection<Point> {
	const features: Feature<Point>[] = point === undefined
		? []
		: [{ type: 'Feature', geometry: { type: 'Point', coordinates: [point.lon, point.lat] }, properties: {} }]
	return { type: 'FeatureCollection', features }
}

/** The box around all located places; null when none has coordinates. */
export function placesBounds(places: readonly Place[]): Bounds | null {
	const located = places.filter(hasCoordinates)
	if (located.length === 0) {
		return null
	}
	const longitudes = located.map((place) => place.longitude)
	const latitudes = located.map((place) => place.latitude)
	return [Math.min(...longitudes), Math.min(...latitudes), Math.max(...longitudes), Math.max(...latitudes)]
}
