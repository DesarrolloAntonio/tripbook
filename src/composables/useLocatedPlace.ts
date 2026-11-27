/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ComputedRef, Ref } from 'vue'
import type { Place } from '../api/types.ts'
import type { LocatedPlace } from '../utils/placeGeoJson.ts'

import { computed } from 'vue'
import { hasCoordinates } from '../utils/placeGeoJson.ts'

/** The place when it has coordinates (what the map actions need), otherwise undefined. */
export function useLocatedPlace(place: Ref<Place>): ComputedRef<LocatedPlace | undefined> {
	return computed(() => hasCoordinates(place.value) ? place.value : undefined)
}
