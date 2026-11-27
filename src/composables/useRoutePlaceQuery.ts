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
import { reportError } from '../reportError.ts'
import { usePlacesStore } from '../stores/places.ts'

/** The collection a route is scoped to (`/collection/:collectionId/...`), if any. */
export function collectionOf(route: Pick<RouteLocationNormalizedLoaded, 'params'>): string | undefined {
	const { collectionId } = route.params
	return typeof collectionId === 'string' ? collectionId : undefined
}

/** The filter a route asks for: its query, plus the collection of a collection route. */
export function placeFilterOf(route: Pick<RouteLocationNormalizedLoaded, 'params' | 'query'>): PlaceFilter {
	const collection = collectionOf(route)
	const query: LocationQuery = collection === undefined ? route.query : { ...route.query, collection }
	return parsePlaceQuery(query)
}

/** The grid lists pages of places; the map lists every match. */
export type PlaceListScope = 'grid' | 'map'

/** Keeps the places store on the route's filter: a changed filter reloads the list of `scope`. */
export function useRoutePlaceQuery(scope: PlaceListScope = 'grid'): void {
	const route = useRoute()
	const places = usePlacesStore()

	function isLoadedFor(filter: PlaceFilter): boolean {
		return scope === 'map' ? places.isMapLoadedFor(filter) : places.loaded && samePlaceQuery(filter, places.query)
	}

	async function load(filter: PlaceFilter): Promise<void> {
		if (scope === 'map') {
			await places.loadAllForMap(filter)
		} else {
			places.setQuery(filter)
			await places.loadPage(true)
		}
	}

	// The filter is a new object whenever the URL changes (also when the map pans): reload only for another filter.
	watch(() => placeFilterOf(route), async (filter) => {
		if (isLoadedFor(filter)) {
			return
		}
		try {
			await load(filter)
		} catch (error) {
			reportError(t('tripbook', 'Could not load the places'), error)
		}
	}, { immediate: true })
}
