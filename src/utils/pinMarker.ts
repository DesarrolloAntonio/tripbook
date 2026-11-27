/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type * as MapLibreModule from 'maplibre-gl'
import type { Map as MapLibreMap, Marker } from 'maplibre-gl'
import type { LatLon } from './geo.ts'

type MapLibre = typeof MapLibreModule

/** Close enough to place a pin on a building. */
const PIN_ZOOM = 15

/** One draggable marker for picking a location; `onDropped` gets where the user dropped it. */
export function createPinMarker(maplibre: MapLibre, map: MapLibreMap, onDropped: (point: LatLon) => void) {
	let marker: Marker | undefined

	function create(at: [number, number]): Marker {
		const created = new maplibre.Marker({ draggable: true }).setLngLat(at).addTo(map)
		created.on('dragend', () => {
			const { lat, lng } = created.getLngLat()
			onDropped({ lat, lon: lng })
		})
		return created
	}

	/** Puts the marker at `pin` (none when null), bringing it into view if needed. */
	function show(pin: LatLon | null | undefined): void {
		if (pin === null || pin === undefined) {
			marker?.remove()
			marker = undefined
			return
		}
		const lngLat: [number, number] = [pin.lon, pin.lat]
		if (marker === undefined) {
			marker = create(lngLat)
		} else {
			marker.setLngLat(lngLat)
		}
		if (!map.getBounds().contains(lngLat)) {
			map.easeTo({ center: lngLat, zoom: Math.max(map.getZoom(), PIN_ZOOM) })
		}
	}

	return { show }
}
