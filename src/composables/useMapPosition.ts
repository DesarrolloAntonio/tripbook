/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { LocationQueryRaw } from 'vue-router'
import type { MapPosition } from '../models/mapPosition.ts'

import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { logger } from '../logger.ts'
import { initialMapPosition, MAP_POSITION_STORAGE_KEY, parseMapPositionQuery, toMapPositionQuery } from '../models/mapPosition.ts'

/** Storage can be unavailable (blocked, full, private mode): the position is then only kept in the URL. */
function readSavedPosition(): string | null {
	try {
		return localStorage.getItem(MAP_POSITION_STORAGE_KEY)
	} catch (error) {
		logger.warn('Could not read the saved map position', { error })
		return null
	}
}

function savePosition(position: MapPosition): void {
	try {
		localStorage.setItem(MAP_POSITION_STORAGE_KEY, JSON.stringify(position))
	} catch (error) {
		logger.warn('Could not save the map position', { error })
	}
}

/** The map position kept in the URL (shareable) and in localStorage (the next visit). */
export function useMapPosition() {
	const route = useRoute()
	const router = useRouter()

	/** Read once: later changes come from the map itself. Null means "fit the places". */
	const initial = initialMapPosition(route.query, readSavedPosition())

	/**
	 * The position of the URL: where the map is to look when something else than the map
	 * changes it ("Show on map", Back and Forward).
	 */
	const requested = computed(() => parseMapPositionQuery(route.query))

	function remember(position: MapPosition): Promise<unknown> {
		savePosition(position)
		return router.replace({ query: { ...route.query, ...toMapPositionQuery(position) } })
	}

	/** `query` plus the position now in the URL, so changing the filter does not move the map. */
	function withPosition(query: LocationQueryRaw): LocationQueryRaw {
		const current = parseMapPositionQuery(route.query)
		return current === null ? query : { ...query, ...toMapPositionQuery(current) }
	}

	return { initial, requested, remember, withPosition }
}
