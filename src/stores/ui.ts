/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { RouteLocationNormalized } from 'vue-router'

import { defineStore } from 'pinia'
import { ref } from 'vue'
import { RouteName } from '../routeNames.ts'

export type ViewMode = 'grid' | 'map'

/** What the page shows; follows the route so every state is deep-linkable. */
export const useUiStore = defineStore('ui', () => {
	const view = ref<ViewMode>('grid')
	const sidebarPlaceId = ref<string | null>(null)
	const settingsOpen = ref(false)

	function followRoute(route: Pick<RouteLocationNormalized, 'name' | 'params'>): void {
		view.value = route.name === RouteName.Map || route.name === RouteName.MapPlace ? 'map' : 'grid'
		const id = route.params.id
		const opensPlace = route.name === RouteName.Place || route.name === RouteName.MapPlace
		sidebarPlaceId.value = opensPlace && typeof id === 'string' ? id : null
	}

	function openSettings(): void {
		settingsOpen.value = true
	}

	return { view, sidebarPlaceId, settingsOpen, followRoute, openSettings }
})
