/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { FeatureCollection, LineString } from 'geojson'
import type { AddLayerObject } from 'maplibre-gl'
import type { RouteSegment, TripRoute } from '../api/types.ts'
import type { MapColors } from './mapColors.ts'

export const ROUTE_SOURCE = 'trip-route'

const LINE_WIDTH = 4

/** See-through, so that the roads and names under the line stay readable. */
const LINE_OPACITY = 0.7

/** Dot and gap of a walking stretch, in line widths. */
const FOOT_DASHES = [0.25, 1.5]

/** Dash and gap of a straight leg, in line widths. */
const STRAIGHT_DASHES = [1, 2]

/** The stretches of the route as lines that know whether they follow a road. */
export function routeToGeoJson(route: TripRoute): FeatureCollection<LineString, Pick<RouteSegment, 'kind'>> {
	return {
		type: 'FeatureCollection',
		features: route.segments.map((segment) => ({
			type: 'Feature',
			geometry: { type: 'LineString', coordinates: segment.coordinates },
			properties: { kind: segment.kind },
		})),
	}
}

function lineLayer(kind: RouteSegment['kind'], colors: MapColors, dashes?: number[]): AddLayerObject {
	return {
		id: `${ROUTE_SOURCE}-${kind}`,
		type: 'line',
		source: ROUTE_SOURCE,
		filter: ['==', ['get', 'kind'], kind],
		layout: { 'line-join': 'round', 'line-cap': 'round' },
		paint: {
			'line-color': colors.planned,
			'line-width': LINE_WIDTH,
			'line-opacity': LINE_OPACITY,
			...(dashes === undefined ? {} : { 'line-dasharray': dashes }),
		},
	}
}

/** A solid line along roads, dots along footpaths, and dashes where the way is not known (a flight, a ferry, no answer). */
export function routeLayers(colors: MapColors): AddLayerObject[] {
	return [
		lineLayer('road', colors),
		lineLayer('foot', colors, FOOT_DASHES),
		lineLayer('straight', colors, STRAIGHT_DASHES),
	]
}
