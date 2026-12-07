/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { UpdateStopFields } from '../api/types.ts'
import type { StopPlaceDecision } from '../models/stopPlaces.ts'

import { t } from '../l10n.ts'
import { reportError } from '../reportError.ts'
import { useTripPlacesStore } from '../stores/tripPlaces.ts'
import { useTripsStore } from '../stores/trips.ts'

async function attempt(failure: string, action: () => Promise<void>): Promise<void> {
	try {
		await action()
	} catch (error) {
		reportError(failure, error)
	}
}

/** The edits of the stops of the open trip; a failed one is told to the user. */
export function useStopEditing() {
	const trips = useTripsStore()
	const tripPlaces = useTripPlacesStore()

	function decide(decision: StopPlaceDecision): Promise<void> {
		switch (decision.kind) {
			case 'confirm':
				return tripPlaces.confirm(decision.stop.id, decision.placeId)
			case 'reject':
				return tripPlaces.reject(decision.stop, decision.placeId)
			default:
				return tripPlaces.undecide(decision.stop)
		}
	}

	return {
		renameStop: (stopId: string, name: string | null) => attempt(t('tripbook', 'Could not rename the stop'), () => trips.renameStop(stopId, name)),
		saveStopNote: (stopId: string, note: string | null) => attempt(t('tripbook', 'Could not save the note'), () => trips.setStopNote(stopId, note)),
		updateStop: (stopId: string, fields: UpdateStopFields) => attempt(t('tripbook', 'Could not update the stop'), () => trips.updateStop(stopId, fields)),
		reorderStops: (stopIds: string[]) => attempt(t('tripbook', 'Could not reorder the stops'), () => trips.reorderStops(stopIds)),
		deleteStop: (stopId: string) => attempt(t('tripbook', 'Could not delete the stop'), () => trips.removeStop(stopId)),
		mergeStops: (stopId: string, intoId: string) => attempt(t('tripbook', 'Could not merge the stops'), () => trips.mergeStops(stopId, intoId)),
		splitStop: (stopId: string, fromPhotoId: string) => attempt(t('tripbook', 'Could not start a new stop'), () => trips.splitStop(stopId, fromPhotoId)),
		decidePlace: (decision: StopPlaceDecision) => attempt(t('tripbook', 'Could not save the place of the stop'), () => decide(decision)),
		movePhoto: (photoId: string, stopId: string) => attempt(t('tripbook', 'Could not move the photo'), () => trips.movePhoto(photoId, stopId)),
	}
}
