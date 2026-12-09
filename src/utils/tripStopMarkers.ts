/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type * as MapLibre from 'maplibre-gl'
import type { TripStop } from '../models/tripStops.ts'

import { stopTitle } from './stopLabels.ts'

/** The class of the number of a stop on the map; TripMap styles it. */
export const STOP_MARKER_CLASS = 'trip-map-stop'

/** Applied to the currently focused stop marker on the map. */
export const STOP_MARKER_ACTIVE_CLASS = 'trip-map-stop--active'

/** Lifts the number over the thumbnail of the photos taken there, which sits on the same spot. */
const OFFSET_ABOVE_THUMBNAIL: [number, number] = [0, -26]

function numberOf(stop: TripStop, active: boolean, open: (stopId: string) => void): HTMLElement {
	const element = document.createElement('button')
	element.type = 'button'
	element.className = active ? `${STOP_MARKER_CLASS} ${STOP_MARKER_ACTIVE_CLASS}` : STOP_MARKER_CLASS
	const label = stopTitle(stop)
	element.textContent = String(stop.number)
	element.title = label
	element.setAttribute('aria-label', `${stop.number}. ${label}`)
	element.addEventListener('click', () => open(stop.stop.id))
	return element
}

/**
 * The numbers of the stops on the map. The returned function shows those of the stops it is
 * given, in place of the ones shown before.
 */
export function createStopMarkers(maplibre: typeof MapLibre, map: MapLibre.Map, open: (stopId: string) => void): (stops: TripStop[], activeStopId?: string | null) => void {
	let markers: MapLibre.Marker[] = []

	return (stops, activeStopId = null) => {
		markers.forEach((marker) => marker.remove())
		markers = stops.flatMap((stop) => stop.position === null
			? []
			: [new maplibre.Marker({ element: numberOf(stop, stop.stop.id === activeStopId, open), anchor: 'bottom', offset: OFFSET_ABOVE_THUMBNAIL })
					.setLngLat([stop.position.lon, stop.position.lat])
					.addTo(map)])
	}
}
