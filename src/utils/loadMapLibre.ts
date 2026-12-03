/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type * as MapLibre from 'maplibre-gl'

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
