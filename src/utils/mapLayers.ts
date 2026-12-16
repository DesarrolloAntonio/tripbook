/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { AddLayerObject, ExpressionSpecification } from 'maplibre-gl'
import type { MapColors } from './mapColors.ts'

export const PLACES_SOURCE = 'places'

export const HOME_SOURCE = 'home'

export const CLUSTER_LAYER = 'place-clusters'

export const CLUSTER_COUNT_LAYER = 'place-cluster-counts'

export const POINT_VISITED_RING_LAYER = 'place-visited-rings'

export const POINT_LAYER = 'place-points'

export const POINT_ICON_LAYER = 'place-icons'

export const HOME_LAYER = 'home-marker'

/** Clustering as the spec asks: 50 px radius, no clusters beyond zoom 12. */
export const CLUSTER_OPTIONS = { cluster: true, clusterRadius: 50, clusterMaxZoom: 12 } as const

/** A glyph set that the default style (OpenFreeMap) provides. */
const LABEL_FONT = ['Noto Sans Regular']

const POINT_RADIUS = 11

/** Outer halo around every visited place so visited vs. planned stays clear even with custom category colors. */
const VISITED_RING_RADIUS = POINT_RADIUS + 4

/** Larger than a place, so the home stands out. */
const HOME_RADIUS = 14

const MARKER_OUTLINE_WIDTH = 2

const CLUSTER_LABEL_SIZE = 13

/** Cluster circles stay neutral dark slate in every theme, so their count stays white. */
export const CLUSTER_TEXT_COLOR = '#ffffff'

/** A place in a custom category has the category's color (its `color` key); the others show their status. */
function placeColor(colors: MapColors): ExpressionSpecification {
	const byStatus: ExpressionSpecification = ['match', ['get', 'status'], 'visited', colors.visited, colors.planned]
	// The typings only know matches of a fixed length.
	return ['match', ['get', 'color'], ...Object.entries(colors.categories).flat(), byStatus] as unknown as ExpressionSpecification
}

/** The layers of the places source (clusters, their counts, single places) and of the home. */
export function mapLayers(colors: MapColors): AddLayerObject[] {
	return [
		{
			id: CLUSTER_LAYER,
			type: 'circle',
			source: PLACES_SOURCE,
			filter: ['has', 'point_count'],
			paint: {
				'circle-color': colors.cluster,
				// Bigger circles for bigger clusters: 16 px below 10 places, 20 px below 50, 26 px beyond.
				'circle-radius': ['step', ['get', 'point_count'], 16, 10, 20, 50, 26],
				'circle-stroke-width': MARKER_OUTLINE_WIDTH,
				'circle-stroke-color': colors.onMarker,
			},
		},
		{
			id: CLUSTER_COUNT_LAYER,
			type: 'symbol',
			source: PLACES_SOURCE,
			filter: ['has', 'point_count'],
			layout: { 'text-field': ['get', 'point_count_abbreviated'], 'text-font': LABEL_FONT, 'text-size': CLUSTER_LABEL_SIZE },
			paint: { 'text-color': CLUSTER_TEXT_COLOR },
		},
		{
			id: POINT_VISITED_RING_LAYER,
			type: 'circle',
			source: PLACES_SOURCE,
			filter: ['all', ['!', ['has', 'point_count']], ['==', ['get', 'status'], 'visited']],
			paint: {
				'circle-color': 'rgba(0, 0, 0, 0)',
				'circle-radius': VISITED_RING_RADIUS,
				'circle-stroke-width': 2.5,
				'circle-stroke-color': colors.visited,
			},
		},
		{
			id: POINT_LAYER,
			type: 'circle',
			source: PLACES_SOURCE,
			filter: ['!', ['has', 'point_count']],
			paint: {
				'circle-color': placeColor(colors),
				'circle-radius': POINT_RADIUS,
				'circle-stroke-width': MARKER_OUTLINE_WIDTH,
				'circle-stroke-color': colors.onMarker,
			},
		},
		{
			id: POINT_ICON_LAYER,
			type: 'symbol',
			source: PLACES_SOURCE,
			filter: ['!', ['has', 'point_count']],
			// The images are registered by addCategoryIcons.
			layout: { 'icon-image': ['get', 'image'], 'icon-allow-overlap': true, 'icon-ignore-placement': true },
		},
		{
			id: HOME_LAYER,
			type: 'circle',
			source: HOME_SOURCE,
			paint: {
				'circle-color': colors.home,
				'circle-radius': HOME_RADIUS,
				'circle-stroke-width': MARKER_OUTLINE_WIDTH * 2,
				'circle-stroke-color': colors.onMarker,
			},
		},
	]
}
