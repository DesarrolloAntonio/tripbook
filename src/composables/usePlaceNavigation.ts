/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { RouteLocationRaw } from 'vue-router'

import { useRoute, useRouter } from 'vue-router'
import { PLACE_ZOOM, toMapPositionQuery } from '../models/mapPosition.ts'
import { RouteName, VIEW_ROUTES } from '../routeNames.ts'
import { useUiStore } from '../stores/ui.ts'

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

	/** Where the form of a new place opens (also the link that invites to add one). */
	function newPlaceLocation(): RouteLocationRaw {
		return locationOf(VIEW_ROUTES[ui.view].newPlace)
	}

	/** Opens the place over the map, which looks at it. */
	function showOnMap(place: { id: string, latitude: number, longitude: number }): Promise<unknown> {
		const position = toMapPositionQuery({ lat: place.latitude, lon: place.longitude, zoom: PLACE_ZOOM })
		return router.push({ name: RouteName.MapPlace, params: { id: place.id }, query: { ...route.query, ...position } })
	}

	/** The form of a new place over the grid, which starts with what the stop of the trip tells. */
	function createPlaceFromStop(stopId: string): Promise<unknown> {
		return router.push({ name: RouteName.NewPlace, query: { stop: stopId } })
	}

	return {
		placeLocation,
		createPlaceFromStop,
		newPlaceLocation,
		showOnMap,
		showList: () => router.push(locationOf(VIEW_ROUTES[ui.view].list)),
		showPlace: (id: string) => router.push(placeLocation(id)),
		createPlace: () => router.push(newPlaceLocation()),
		editPlace: (id: string) => router.push(locationOf(VIEW_ROUTES[ui.view].editPlace, { id })),
	}
}
