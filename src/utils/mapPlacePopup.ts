/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type * as MapLibreModule from 'maplibre-gl'
import type { MapLayerMouseEvent, Map as MapLibreMap } from 'maplibre-gl'
import type { PopupPlace } from './mapPopup.ts'

import { buildPopupContent } from './mapPopup.ts'

type MapLibre = typeof MapLibreModule

/** Keeps the card clear of the marker. */
const POPUP_OFFSET = 18

/**
 * One hover card for the places of `layer`: shown while the pointer is over a place, gone when it
 * leaves. `describe` tells what to show for the id of a place.
 */
export function attachPlacePopup(maplibre: MapLibre, map: MapLibreMap, layer: string, describe: (id: string) => PopupPlace | undefined): void {
	const popup = new maplibre.Popup({ closeButton: false, closeOnClick: false, offset: POPUP_OFFSET, className: 'place-popup' })

	map.on('mouseenter', layer, (event: MapLayerMouseEvent) => {
		const feature = event.features?.[0]
		const id: unknown = feature?.properties.id
		const place = typeof id === 'string' ? describe(id) : undefined
		if (feature?.geometry.type !== 'Point' || place === undefined) {
			return
		}
		const [lon, lat] = feature.geometry.coordinates
		if (lon !== undefined && lat !== undefined) {
			popup.setLngLat([lon, lat]).setDOMContent(buildPopupContent(place)).addTo(map)
		}
	})
	map.on('mouseleave', layer, () => popup.remove())
}
