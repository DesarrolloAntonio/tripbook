/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type * as MapLibreModule from 'maplibre-gl'
import type { MapLayerMouseEvent, Map as MapLibreMap } from 'maplibre-gl'
import type { Place, PlaceTravel } from '../api/types.ts'
import type { PopupPlace } from './mapPopup.ts'

import { photoPreviewUrl } from '../api/photos.ts'
import { travelText } from './formatTravel.ts'
import { buildPopupContent } from './mapPopup.ts'

type MapLibre = typeof MapLibreModule

/** A place the map can show; only the listed ones know their drive time. */
export type MappablePlace = Place & { travel?: PlaceTravel | null }

/** Keeps the card clear of the marker. */
const POPUP_OFFSET = 18

const POPUP_COVER_SIZE = 160

/** What the hover card tells about the place `id`, if the map has it. Without a home there is no drive time to tell. */
export function popupPlaceById(places: readonly MappablePlace[], homeSet: boolean, id: string): PopupPlace | undefined {
	const place = places.find((candidate) => candidate.id === id)
	if (place === undefined) {
		return undefined
	}
	return {
		name: place.name,
		detail: homeSet ? travelText(place.travel ?? null, true) : null,
		coverUrl: place.coverPhotoId === null ? null : photoPreviewUrl(place.coverPhotoId, POPUP_COVER_SIZE, POPUP_COVER_SIZE),
	}
}

/**
 * One hover card for the places of `layer`: shown while the pointer is over a place, gone when it
 * leaves or the map moves. `describe` tells what to show for the id of a place. Returns how to hide it.
 */
export function attachPlacePopup(maplibre: MapLibre, map: MapLibreMap, layer: string, describe: (id: string) => PopupPlace | undefined): () => void {
	const popup = new maplibre.Popup({ closeButton: false, closeOnClick: false, offset: POPUP_OFFSET, className: 'place-popup' })
	const hide = () => popup.remove()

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
	map.on('mouseleave', layer, hide)
	map.on('movestart', hide)
	return hide
}
