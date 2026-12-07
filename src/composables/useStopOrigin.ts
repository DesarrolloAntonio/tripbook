/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PlaceDraft } from '../models/placeDraft.ts'

import { useRoute, useRouter } from 'vue-router'
import { addTripPhoto } from '../api/photos.ts'
import { t } from '../l10n.ts'
import { draftOfStop } from '../models/stopPlaces.ts'
import { stopsOf } from '../models/tripStops.ts'
import { reportError } from '../reportError.ts'
import { RouteName } from '../routeNames.ts'
import { useTripPlacesStore } from '../stores/tripPlaces.ts'
import { useTripsStore } from '../stores/trips.ts'

/** The stop of the open trip that a new place is made from. */
export interface StopOrigin {
	/** What the stop already tells about the place. */
	draft: Partial<PlaceDraft>
	/** The place was saved: the stop was at it, its first photo is the photo of the place, and the trip shows again. */
	placeSaved: (placeId: string) => Promise<void>
	/** Back to the trip, without a place. */
	leave: () => Promise<unknown>
}

/** Null when the form was not opened from a stop, or its trip is not the open one any more. */
export function useStopOrigin(): StopOrigin | null {
	const route = useRoute()
	const router = useRouter()
	const trip = useTripsStore().current
	const tripPlaces = useTripPlacesStore()
	const stop = trip === null ? undefined : stopsOf(trip.stops, trip.photos).find((candidate) => candidate.stop.id === route.query.stop)
	if (trip === null || stop === undefined) {
		return null
	}

	/** The place is there without its photo too: only that is told. */
	async function addPhoto(placeId: string): Promise<void> {
		try {
			await addTripPhoto(placeId, stop!.photos[0]!.id)
		} catch (error) {
			reportError(t('tripbook', 'Could not add the photo of the stop to the place'), error)
		}
	}

	const leave = () => router.push({ name: RouteName.Trip, params: { tripId: trip.id } })

	return {
		draft: draftOfStop(stop),
		leave,
		async placeSaved(placeId) {
			if (stop.photos.length > 0) {
				await addPhoto(placeId)
			}
			await tripPlaces.confirm(stop.stop.id, placeId)
			await leave()
		},
	}
}
