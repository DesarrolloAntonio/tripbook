/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { MapPosition } from '../models/mapPosition.ts'

import { useRoute, useRouter } from 'vue-router'
import { initialMapPosition, MAP_POSITION_STORAGE_KEY, toMapPositionQuery } from '../models/mapPosition.ts'

/** The map position kept in the URL (shareable) and in localStorage (the next visit). */
export function useMapPosition() {
	const route = useRoute()
	const router = useRouter()

	/** Read once: later changes come from the map itself. Null means "fit the places". */
	const initial = initialMapPosition(route.query, localStorage.getItem(MAP_POSITION_STORAGE_KEY))

	function remember(position: MapPosition): Promise<unknown> {
		localStorage.setItem(MAP_POSITION_STORAGE_KEY, JSON.stringify(position))
		return router.replace({ query: { ...route.query, ...toMapPositionQuery(position) } })
	}

	return { initial, remember }
}
