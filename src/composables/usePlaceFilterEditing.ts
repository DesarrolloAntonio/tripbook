/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PlaceFilter } from '../api/places.ts'

import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { toRouteQuery, withoutFilter } from '../models/placeQuery.ts'
import { collectionOf, placeFilterOf } from './useRoutePlaceQuery.ts'

/**
 * The filter the user can edit on the current route, and the means to change it: the URL is
 * the source of truth. A collection route owns its collection, so that one is not editable.
 */
export function usePlaceFilterEditing() {
	const route = useRoute()
	const router = useRouter()

	const collectionId = computed(() => collectionOf(route))
	const collectionFixed = computed(() => collectionId.value !== undefined)
	const filter = computed(() => {
		const routeFilter = placeFilterOf(route)
		return collectionFixed.value ? withoutFilter(routeFilter, 'collection') : routeFilter
	})

	function apply(changed: PlaceFilter): Promise<unknown> {
		return router.push({ query: toRouteQuery(changed) })
	}

	/** Drops every filter, keeps the sort. */
	function clear(): Promise<unknown> {
		const { sort, order } = filter.value
		return apply({ sort, order })
	}

	return { filter, collectionId, collectionFixed, apply, clear }
}
