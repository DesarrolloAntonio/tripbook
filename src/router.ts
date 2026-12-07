/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { RouteRecordRaw } from 'vue-router'

import { generateUrl } from '@nextcloud/router'
import { createRouter, createWebHistory } from 'vue-router'
import PlacesView from './views/PlacesView.vue'
import { RouteName } from './routeNames.ts'
import { useUiStore } from './stores/ui.ts'

// Lazy: MapLibre is large and only needed on the map.
const loadMapView = () => import('./views/MapView.vue')

// Lazy: only needed once trips or a trip is opened.
const loadTripsView = () => import('./views/TripsView.vue')
const loadTripView = () => import('./views/TripView.vue')

// The server renders the same page for each of these paths (PageController).
export const routes: RouteRecordRaw[] = [
	{ path: '/', name: RouteName.Places, component: PlacesView },
	{ path: '/map', name: RouteName.Map, component: loadMapView },
	// The place form is a modal over either view; these keep the view under it.
	{ path: '/map/place/new', name: RouteName.MapNewPlace, component: loadMapView },
	{ path: '/map/place/:id/edit', name: RouteName.MapEditPlace, component: loadMapView },
	// The same view as /map, with the sidebar open: the map stays under it and keeps its position in the query.
	{ path: '/map/place/:id', name: RouteName.MapPlace, component: loadMapView },
	{ path: '/place/new', name: RouteName.NewPlace, component: PlacesView },
	{ path: '/place/:id/edit', name: RouteName.EditPlace, component: PlacesView },
	{ path: '/place/:id', name: RouteName.Place, component: PlacesView },
	// A collection is the grid filtered by it; its places open over it like those of the grid.
	{ path: '/collection/:collectionId', name: RouteName.Collection, component: PlacesView },
	{ path: '/collection/:collectionId/place/new', name: RouteName.CollectionNewPlace, component: PlacesView },
	{ path: '/collection/:collectionId/place/:id/edit', name: RouteName.CollectionEditPlace, component: PlacesView },
	{ path: '/collection/:collectionId/place/:id', name: RouteName.CollectionPlace, component: PlacesView },
	{ path: '/trips', name: RouteName.Trips, component: loadTripsView },
	{ path: '/trip/:tripId', name: RouteName.Trip, component: loadTripView },
	{ path: '/:unknown(.*)*', redirect: { name: RouteName.Places } },
]

/** The app's router; install Pinia first, as the UI store follows every navigation. */
export function createAppRouter() {
	const router = createRouter({
		history: createWebHistory(generateUrl('/apps/tripbook')),
		routes,
	})
	router.afterEach((route) => useUiStore().followRoute(route))
	return router
}
