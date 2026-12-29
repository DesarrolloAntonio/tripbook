/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { RouteLocationRaw } from 'vue-router'
import type { PlaceFilter } from '../api/places.ts'

import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { toRouteQuery } from '../models/placeQuery.ts'
import { RouteName, VIEW_ROUTES } from '../routeNames.ts'
import { placeFilterOf } from './useRoutePlaceQuery.ts'

/** The filter a navigation item stands for; `{}` is "All places". */
export type NavigationFilter = Pick<PlaceFilter, 'status' | 'category'>

/** The grid and the pages opened over it. */
const GRID_ROUTES: readonly RouteName[] = Object.values(VIEW_ROUTES.grid)

/**
 * Navigation items that filter the grid. They are not router links: a router link is active
 * on its path whatever the query, and all of them share the path `/`.
 */
export function useNavigationFilter() {
	const route = useRoute()
	const router = useRouter()
	const current = computed(() => placeFilterOf(route))

	function isActive(filter: NavigationFilter): boolean {
		const { status, category, tags, collection, minRating, maxDriveSeconds } = current.value
		return GRID_ROUTES.some((name) => name === route.name)
			&& status === filter.status
			&& category === filter.category
			&& [collection, minRating, maxDriveSeconds].every((other) => other === undefined)
			&& (tags === undefined || tags.length === 0)
	}

	/** The grid with only this filter; the search text and the sort stay. */
	function target(filter: NavigationFilter): RouteLocationRaw {
		const { search, sort, order } = current.value
		return { name: RouteName.Places, query: toRouteQuery({ search, sort, order, ...filter }) }
	}

	function href(filter: NavigationFilter): string {
		return router.resolve(target(filter)).href
	}

	/** Follows the link in the app, unless a modifier key asks the browser for a new tab or window. */
	async function follow(event: MouseEvent, filter: NavigationFilter): Promise<void> {
		if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
			return
		}
		event.preventDefault()
		await router.push(target(filter))
	}

	return { isActive, href, follow }
}
