/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Ref } from 'vue'
import type { PlaceVisit } from '../api/types.ts'

import { ref, watch } from 'vue'
import { listPlaceVisits } from '../api/places.ts'
import { logger } from '../logger.ts'

/** The stops of the user's trips that were at the place shown; none while they load or when they cannot be read. */
export function usePlaceVisits(placeId: Ref<string>) {
	const visits = ref<PlaceVisit[]>([])

	watch(placeId, async (id) => {
		visits.value = []
		try {
			const loaded = await listPlaceVisits(id)
			if (placeId.value === id) {
				visits.value = loaded
			}
		} catch (error) {
			// The place is shown without them: nothing the user asked for failed.
			logger.info('Could not load the visits to the place', { error })
		}
	}, { immediate: true })

	return { visits }
}
