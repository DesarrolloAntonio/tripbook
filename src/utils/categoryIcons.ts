/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Map as MapLibreMap } from 'maplibre-gl'
import type { Category } from '../api/types.ts'

import { mdiBed, mdiCastle, mdiCompass, mdiHiking, mdiMapMarkerOutline } from '@mdi/js'
import { CATEGORIES } from '../api/types.ts'

/** The same icons as CategoryIcon.vue, as SVG paths. */
export const CATEGORY_ICON_PATHS: Record<Category, string> = {
	general: mdiMapMarkerOutline,
	place: mdiCastle,
	hotel: mdiBed,
	tour: mdiCompass,
	route: mdiHiking,
}

/** MDI paths are drawn on a 24 x 24 grid. */
const ICON_GRID = 24

/** The size of the icon in pixels. */
export const MARKER_ICON_SIZE = 14

function renderIcon(path: string, color: string): ImageData {
	const canvas = document.createElement('canvas')
	canvas.width = MARKER_ICON_SIZE
	canvas.height = MARKER_ICON_SIZE
	const context = canvas.getContext('2d')
	if (context === null) {
		throw new Error('A 2D canvas is needed to draw the marker icons')
	}
	context.scale(MARKER_ICON_SIZE / ICON_GRID, MARKER_ICON_SIZE / ICON_GRID)
	context.fillStyle = color
	context.fill(new Path2D(path))
	return context.getImageData(0, 0, MARKER_ICON_SIZE, MARKER_ICON_SIZE)
}

/** Registers one image per category, named like the category (the symbol layer looks them up). */
export function addCategoryIcons(map: Pick<MapLibreMap, 'addImage'>, color: string): void {
	for (const category of CATEGORIES) {
		map.addImage(category, renderIcon(CATEGORY_ICON_PATHS[category], color))
	}
}
