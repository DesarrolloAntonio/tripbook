/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type * as MapLibre from 'maplibre-gl'

const EMPTY_STYLE_IMAGE = { width: 1, height: 1, data: new Uint8Array(4) }

/** MapLibre, fetched with the first map rather than with the app: it is large. */
export async function loadMapLibre(): Promise<typeof MapLibre> {
	const [maplibre, worker] = await Promise.all([
		import('maplibre-gl'),
		import('maplibre-gl/dist/maplibre-gl-worker.mjs?url'),
		import('maplibre-gl/dist/maplibre-gl.css'),
	])
	// The build has to ship the worker file itself; by default MapLibre looks for it next to its own chunk.
	maplibre.setWorkerUrl(worker.default)
	return maplibre
}

/**
 * Supplies a transparent 1x1 placeholder for style icons absent from the sprite sheet.
 * Uses `setMissingStyleImageResolver` so MapLibre resolves the icon before logging a warning,
 * with `styleimagemissing` as a fallback.
 */
export function ignoreMissingStyleImages(map: MapLibre.Map): void {
	const supplyPlaceholder = (id: string): void => {
		if (!map.hasImage(id)) {
			map.addImage(id, EMPTY_STYLE_IMAGE)
		}
	}
	if (typeof map.setMissingStyleImageResolver === 'function') {
		map.setMissingStyleImageResolver(supplyPlaceholder)
	}
	map.on('styleimagemissing', ({ id }) => supplyPlaceholder(id))
}
