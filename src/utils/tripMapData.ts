/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { FeatureCollection, Point } from 'geojson'
import type { AddLayerObject } from 'maplibre-gl'
import type { TripPhoto } from '../api/types.ts'
import type { TripStop } from '../models/tripStops.ts'
import type { Bounds } from './placeGeoJson.ts'

export const PHOTOS_SOURCE = 'trip-photos'

export const PHOTO_CLUSTER_LAYER = 'trip-photo-clusters'

export const PHOTO_POINT_LAYER = 'trip-photo-points'

const PHOTO_CLUSTER_COUNT_LAYER = 'trip-photo-cluster-counts'

/** Photos are grouped up to this zoom; a cluster that is still one beyond it holds photos taken in one spot. */
export const PHOTO_CLUSTER_MAX_ZOOM = 17

/** Photos cluster at every zoom, so that thumbnails never pile up on one spot. */
export const PHOTO_CLUSTER_OPTIONS = { cluster: true, clusterRadius: 50, clusterMaxZoom: PHOTO_CLUSTER_MAX_ZOOM } as const

/** A glyph set that the default style (OpenFreeMap) provides. */
const LABEL_FONT = ['Noto Sans Regular']

const POINT_RADIUS = 7

const OUTLINE_WIDTH = 2

/** Dark charcoal matching the photo cluster count badge, keeping primary blue exclusively for stop numbers. */
const PHOTO_MARKER_COLOR = '#1c1c1e'
const PHOTO_MARKER_TEXT = '#ffffff'

type LocatedPhoto = TripPhoto & { latitude: number, longitude: number }

function locatedPhotos(photos: readonly TripPhoto[]): LocatedPhoto[] {
	return photos.filter((photo): photo is LocatedPhoto => !photo.hidden && photo.latitude !== null && photo.longitude !== null)
}

/** The visible photos that have a position, as map features. */
export function photosToGeoJson(photos: readonly TripPhoto[]): FeatureCollection<Point, { id: string }> {
	return {
		type: 'FeatureCollection',
		features: locatedPhotos(photos).map((photo) => ({
			type: 'Feature',
			// GeoJSON order is longitude, latitude.
			geometry: { type: 'Point', coordinates: [photo.longitude, photo.latitude] },
			properties: { id: photo.id },
		})),
	}
}

/** The box around the visible located photos and located stops; null when neither has a position. */
export function tripMapBounds(photos: readonly TripPhoto[], stops: readonly TripStop[]): Bounds | null {
	const points = [
		...locatedPhotos(photos).map((photo) => ({ lat: photo.latitude, lon: photo.longitude })),
		...stops.map((stop) => stop.position).filter((position) => position !== null),
	]
	if (points.length === 0) {
		return null
	}
	const longitudes = points.map((point) => point.lon)
	const latitudes = points.map((point) => point.lat)
	return [Math.min(...longitudes), Math.min(...latitudes), Math.max(...longitudes), Math.max(...latitudes)]
}

/** The box around the visible located photos; null when none has a position. */
export function photosBounds(photos: readonly TripPhoto[]): Bounds | null {
	return tripMapBounds(photos, [])
}

/** Fallback circles and counts under photo thumbnails, styled in dark charcoal so they never look like blue stop numbers. */
export function photoLayers(): AddLayerObject[] {
	return [
		{
			id: PHOTO_CLUSTER_LAYER,
			type: 'circle',
			source: PHOTOS_SOURCE,
			filter: ['has', 'point_count'],
			paint: {
				'circle-color': PHOTO_MARKER_COLOR,
				// Bigger circles for bigger clusters: 14 px below 10 photos, 18 px below 50, 24 px beyond.
				'circle-radius': ['step', ['get', 'point_count'], 14, 10, 18, 50, 24],
				'circle-stroke-width': OUTLINE_WIDTH,
				'circle-stroke-color': PHOTO_MARKER_TEXT,
			},
		},
		{
			id: PHOTO_CLUSTER_COUNT_LAYER,
			type: 'symbol',
			source: PHOTOS_SOURCE,
			filter: ['has', 'point_count'],
			layout: { 'text-field': ['get', 'point_count_abbreviated'], 'text-font': LABEL_FONT, 'text-size': 12 },
			paint: { 'text-color': PHOTO_MARKER_TEXT },
		},
		{
			id: PHOTO_POINT_LAYER,
			type: 'circle',
			source: PHOTOS_SOURCE,
			filter: ['!', ['has', 'point_count']],
			paint: {
				'circle-color': PHOTO_MARKER_COLOR,
				'circle-radius': POINT_RADIUS,
				'circle-stroke-width': OUTLINE_WIDTH,
				'circle-stroke-color': PHOTO_MARKER_TEXT,
			},
		},
	]
}
