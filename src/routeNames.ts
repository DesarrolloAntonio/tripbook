/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export const RouteName = {
	Places: 'places',
	Map: 'map',
	Place: 'place',
	/** A place opened over the map. */
	MapPlace: 'map-place',
	NewPlace: 'place-new',
	MapNewPlace: 'map-place-new',
	EditPlace: 'place-edit',
	MapEditPlace: 'map-place-edit',
	Collection: 'collection',
	CollectionPlace: 'collection-place',
	CollectionNewPlace: 'collection-place-new',
	CollectionEditPlace: 'collection-place-edit',
	Trips: 'trips',
	Trip: 'trip',
} as const

export type RouteName = typeof RouteName[keyof typeof RouteName]

/** What lies under the sidebar and the place form. */
export type ViewMode = 'grid' | 'map' | 'collection'

export interface ViewRoutes {
	list: RouteName
	place: RouteName
	newPlace: RouteName
	editPlace: RouteName
}

/** The same pages over the grid or over the map, so that the view under them stays. */
export const VIEW_ROUTES: Record<ViewMode, ViewRoutes> = {
	grid: { list: RouteName.Places, place: RouteName.Place, newPlace: RouteName.NewPlace, editPlace: RouteName.EditPlace },
	map: { list: RouteName.Map, place: RouteName.MapPlace, newPlace: RouteName.MapNewPlace, editPlace: RouteName.MapEditPlace },
	collection: {
		list: RouteName.Collection,
		place: RouteName.CollectionPlace,
		newPlace: RouteName.CollectionNewPlace,
		editPlace: RouteName.CollectionEditPlace,
	},
}

/** The view a route lies over; any other route shows the grid. */
export function viewModeOf(name: unknown): ViewMode {
	const modes = Object.keys(VIEW_ROUTES) as ViewMode[]
	return modes.find((mode) => Object.values(VIEW_ROUTES[mode]).some((route) => route === name)) ?? 'grid'
}
