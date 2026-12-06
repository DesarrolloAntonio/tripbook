/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '@nextcloud/l10n'
import { reportError } from '../reportError.ts'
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

	return {
		renameStop: (stopId: string, name: string | null) => attempt(t('tripbook', 'Could not rename the stop'), () => trips.renameStop(stopId, name)),
		mergeStops: (stopId: string, intoId: string) => attempt(t('tripbook', 'Could not merge the stops'), () => trips.mergeStops(stopId, intoId)),
		splitStop: (stopId: string, fromPhotoId: string) => attempt(t('tripbook', 'Could not start a new stop'), () => trips.splitStop(stopId, fromPhotoId)),
		movePhoto: (photoId: string, stopId: string) => attempt(t('tripbook', 'Could not move the photo'), () => trips.movePhoto(photoId, stopId)),
	}
}
