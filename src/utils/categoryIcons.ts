/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Map as MapLibreMap } from 'maplibre-gl'
import type { Category } from '../api/types.ts'

import { mdiBed, mdiCastle, mdiCompass, mdiHiking, mdiMapMarkerOutline } from '@mdi/js'
import { CATEGORIES } from '../api/types.ts'

/** The icon of each category (CategoryIcon.vue and the map markers), as an MDI SVG path. */
export const CATEGORY_ICON_PATHS: Record<Category, string> = {
	general: mdiMapMarkerOutline,
	place: mdiCastle,
	hotel: mdiBed,
	tour: mdiCompass,
	route: mdiHiking,
}

/** MDI paths are drawn on a 24 x 24 grid. */
const ICON_GRID = 24

/** The size of the icon in CSS pixels. */
export const MARKER_ICON_SIZE = 14

/** Draws the icon `size` device pixels wide. */
function renderIcon(path: string, color: string, size: number): ImageData {
	const canvas = document.createElement('canvas')
	canvas.width = size
	canvas.height = size
	const context = canvas.getContext('2d')
	if (context === null) {
		throw new Error('A 2D canvas is needed to draw the marker icons')
	}
	context.scale(size / ICON_GRID, size / ICON_GRID)
	context.fillStyle = color
	context.fill(new Path2D(path))
	return context.getImageData(0, 0, size, size)
}

/**
 * Registers one image per category, named like the category (the symbol layer looks them up),
 * drawn for the screen's pixel density so that they stay sharp.
 */
export function addCategoryIcons(map: Pick<MapLibreMap, 'addImage'>, color: string, devicePixelRatio = window.devicePixelRatio): void {
	const size = Math.round(MARKER_ICON_SIZE * devicePixelRatio)
	for (const category of CATEGORIES) {
		map.addImage(category, renderIcon(CATEGORY_ICON_PATHS[category], color, size), { pixelRatio: size / MARKER_ICON_SIZE })
	}
}
