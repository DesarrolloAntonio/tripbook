/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { RouteName } from '../routeNames.ts'

import { useRoute, useRouter } from 'vue-router'
import { VIEW_ROUTES } from '../routeNames.ts'
import { useUiStore } from '../stores/ui.ts'

/**
 * Moves between the list, the sidebar of a place and the place form over the current view
 * (grid or map), keeping its query: the filters and the map position stay.
 */
export function usePlaceNavigation() {
	const route = useRoute()
	const router = useRouter()
	const ui = useUiStore()

	function go(name: RouteName, params: Record<string, string> = {}): Promise<unknown> {
		return router.push({ name, params, query: route.query })
	}

	return {
		showList: () => go(VIEW_ROUTES[ui.view].list),
		showPlace: (id: string) => go(VIEW_ROUTES[ui.view].place, { id }),
		createPlace: () => go(VIEW_ROUTES[ui.view].newPlace),
		editPlace: (id: string) => go(VIEW_ROUTES[ui.view].editPlace, { id }),
	}
}
