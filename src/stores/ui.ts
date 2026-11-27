/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { RouteLocationNormalized } from 'vue-router'
import type { ViewMode, ViewRoutes } from '../routeNames.ts'

import { defineStore } from 'pinia'
import { ref } from 'vue'
import { VIEW_ROUTES, viewModeOf } from '../routeNames.ts'

type RouteNameOf = RouteLocationNormalized['name']

/** The place form: a new place (`placeId` null) or an existing one. */
export interface PlaceFormTarget {
	placeId: string | null
}

function isRouteOf(page: keyof ViewRoutes, name: RouteNameOf): boolean {
	return Object.values(VIEW_ROUTES).some((routes) => routes[page] === name)
}

function formTargetOf(name: RouteNameOf, id: string | null): PlaceFormTarget | null {
	if (isRouteOf('newPlace', name)) {
		return { placeId: null }
	}
	return isRouteOf('editPlace', name) && id !== null ? { placeId: id } : null
}

/** What the page shows; follows the route so every state is deep-linkable. */
export const useUiStore = defineStore('ui', () => {
	const view = ref<ViewMode>('grid')
	/** The collection the page is scoped to, on the routes of a collection. */
	const collectionId = ref<string | null>(null)
	const sidebarPlaceId = ref<string | null>(null)
	const placeForm = ref<PlaceFormTarget | null>(null)
	const settingsOpen = ref(false)

	function followRoute(route: Pick<RouteLocationNormalized, 'name' | 'params'>): void {
		const id = typeof route.params.id === 'string' ? route.params.id : null
		view.value = viewModeOf(route.name)
		collectionId.value = view.value === 'collection' && typeof route.params.collectionId === 'string' ? route.params.collectionId : null
		// Not open under the edit form: reopened afterwards, it shows what the form saved.
		sidebarPlaceId.value = isRouteOf('place', route.name) ? id : null
		placeForm.value = formTargetOf(route.name, id)
	}

	function openSettings(): void {
		settingsOpen.value = true
	}

	function closeSettings(): void {
		settingsOpen.value = false
	}

	return { view, collectionId, sidebarPlaceId, placeForm, settingsOpen, followRoute, openSettings, closeSettings }
})
