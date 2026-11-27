/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { RouteLocationRaw } from 'vue-router'

import { useRoute, useRouter } from 'vue-router'
import { toMapPositionQuery } from '../models/mapPosition.ts'
import { RouteName, VIEW_ROUTES } from '../routeNames.ts'
import { useUiStore } from '../stores/ui.ts'

/** Close enough to see what lies around a place. */
const SHOW_ON_MAP_ZOOM = 12

/**
 * Moves between the list, the sidebar of a place and the place form over the current view
 * (grid, map or collection), keeping its query: the filters and the map position stay.
 */
export function usePlaceNavigation() {
	const route = useRoute()
	const router = useRouter()
	const ui = useUiStore()

	function locationOf(name: RouteName, params: Record<string, string> = {}): RouteLocationRaw {
		const scope = ui.collectionId === null ? {} : { collectionId: ui.collectionId }
		return { name, params: { ...scope, ...params }, query: route.query }
	}

	/** Where the sidebar of a place opens (also the link of its card). */
	function placeLocation(id: string): RouteLocationRaw {
		return locationOf(VIEW_ROUTES[ui.view].place, { id })
	}

	/** Opens the place over the map, which looks at it. */
	function showOnMap(place: { id: string, latitude: number, longitude: number }): Promise<unknown> {
		const position = toMapPositionQuery({ lat: place.latitude, lon: place.longitude, zoom: SHOW_ON_MAP_ZOOM })
		return router.push({ name: RouteName.MapPlace, params: { id: place.id }, query: { ...route.query, ...position } })
	}

	return {
		placeLocation,
		showOnMap,
		showList: () => router.push(locationOf(VIEW_ROUTES[ui.view].list)),
		showPlace: (id: string) => router.push(placeLocation(id)),
		createPlace: () => router.push(locationOf(VIEW_ROUTES[ui.view].newPlace)),
		editPlace: (id: string) => router.push(locationOf(VIEW_ROUTES[ui.view].editPlace, { id })),
	}
}
