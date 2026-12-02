/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Map as MapLibreMap } from 'maplibre-gl'
import type { BuiltInCategory } from '../api/types.ts'

import {
	mdiBank,
	mdiBeach,
	mdiBed,
	mdiBike,
	mdiBinoculars,
	mdiCamera,
	mdiCar,
	mdiCastle,
	mdiChurch,
	mdiCoffee,
	mdiCompass,
	mdiFerry,
	mdiFlag,
	mdiFood,
	mdiGlassWine,
	mdiHeart,
	mdiHiking,
	mdiHomeCity,
	mdiImageFilterHdr,
	mdiMapMarker,
	mdiMapMarkerOutline,
	mdiPineTree,
	mdiPool,
	mdiSilverwareForkKnife,
	mdiSki,
	mdiSpa,
	mdiStar,
	mdiTent,
	mdiWaterfall,
} from '@mdi/js'
import categoryStyles from '../../img/category-styles.json'
import { BUILT_IN_CATEGORIES } from '../api/types.ts'

/** The icon of each built-in category (CategoryIcon.vue and the map markers), as an MDI SVG path. */
export const CATEGORY_ICON_PATHS: Record<BuiltInCategory, string> = {
	general: mdiMapMarkerOutline,
	place: mdiCastle,
	hotel: mdiBed,
	tour: mdiCompass,
	route: mdiHiking,
}

/** The icon keys a category of the user's own can have, in the order the picker shows them. */
export const CUSTOM_CATEGORY_ICONS: readonly string[] = categoryStyles.icons

/** The MDI path of each key of CUSTOM_CATEGORY_ICONS (the key is the icon's MDI name). */
export const CUSTOM_CATEGORY_ICON_PATHS: Readonly<Record<string, string>> = {
	'map-marker': mdiMapMarker,
	'silverware-fork-knife': mdiSilverwareForkKnife,
	food: mdiFood,
	coffee: mdiCoffee,
	'glass-wine': mdiGlassWine,
	'home-city': mdiHomeCity,
	tent: mdiTent,
	beach: mdiBeach,
	pool: mdiPool,
	spa: mdiSpa,
	'pine-tree': mdiPineTree,
	waterfall: mdiWaterfall,
	'image-filter-hdr': mdiImageFilterHdr,
	binoculars: mdiBinoculars,
	church: mdiChurch,
	bank: mdiBank,
	camera: mdiCamera,
	ferry: mdiFerry,
	car: mdiCar,
	bike: mdiBike,
	ski: mdiSki,
	star: mdiStar,
	heart: mdiHeart,
	flag: mdiFlag,
}

/** The path of a custom icon key; a key this version does not know is drawn like the default (the first). */
export function customIconPath(icon: string): string {
	return CUSTOM_CATEGORY_ICON_PATHS[icon] ?? CUSTOM_CATEGORY_ICON_PATHS[CUSTOM_CATEGORY_ICONS[0] ?? ''] ?? mdiMapMarker
}

/** The map image of a custom icon, prefixed so that it never takes the name of a built-in category's image. */
export function customIconImage(icon: string): string {
	return `custom-${CUSTOM_CATEGORY_ICON_PATHS[icon] === undefined ? CUSTOM_CATEGORY_ICONS[0] : icon}`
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
 * Registers one image per built-in category, named like the category, and one per custom icon
 * (customIconImage), drawn for the screen's pixel density so that they stay sharp. The symbol
 * layer looks them up by the `image` of each place.
 */
export function addCategoryIcons(map: Pick<MapLibreMap, 'addImage'>, color: string, devicePixelRatio = window.devicePixelRatio): void {
	const size = Math.round(MARKER_ICON_SIZE * devicePixelRatio)
	const images: [string, string][] = [
		...BUILT_IN_CATEGORIES.map((category): [string, string] => [category, CATEGORY_ICON_PATHS[category]]),
		...CUSTOM_CATEGORY_ICONS.map((icon): [string, string] => [customIconImage(icon), customIconPath(icon)]),
	]
	for (const [name, path] of images) {
		map.addImage(name, renderIcon(path, color, size), { pixelRatio: size / MARKER_ICON_SIZE })
	}
}
