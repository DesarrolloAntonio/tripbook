/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { LocationQuery, RouteLocationNormalizedLoaded } from 'vue-router'
import type { PlaceFilter } from '../api/places.ts'

import { t } from '@nextcloud/l10n'
import { watch } from 'vue'
import { useRoute } from 'vue-router'
import { parsePlaceQuery, samePlaceQuery } from '../models/placeQuery.ts'
import { reportError } from '../notifications.ts'
import { RouteName } from '../routeNames.ts'
import { usePlacesStore } from '../stores/places.ts'

/** The filter a route asks for: its query, plus the collection of a `/collection/:id` route. */
export function placeFilterOf(route: Pick<RouteLocationNormalizedLoaded, 'name' | 'params' | 'query'>): PlaceFilter {
	const query: LocationQuery = route.name === RouteName.Collection
		? { ...route.query, collection: route.params.id ?? null }
		: route.query
	return parsePlaceQuery(query)
}

/** Keeps the places store on the route's filter: a changed filter reloads the first page. */
export function useRoutePlaceQuery(): void {
	const route = useRoute()
	const places = usePlacesStore()

	watch(() => placeFilterOf(route), async (filter) => {
		if (places.loaded && samePlaceQuery(filter, places.query)) {
			return
		}
		places.setQuery(filter)
		try {
			await places.loadPage(true)
		} catch (error) {
			reportError(t('tripbook', 'Could not load the places'), error)
		}
	}, { immediate: true })
}
