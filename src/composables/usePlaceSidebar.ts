/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Ref } from 'vue'
import type { Place, PlaceFields } from '../api/types.ts'

import { showInfo } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { computed, watch } from 'vue'
import { ApiError, NOT_FOUND } from '../api/http.ts'
import { reportError, reportSaveError } from '../reportError.ts'
import { usePlacesStore } from '../stores/places.ts'
import { usePlaceDeletion } from './usePlaceDeletion.ts'
import { usePlaceNavigation } from './usePlaceNavigation.ts'

/** What the place sidebar does with the place it shows: load, save a change, delete, close. */
export function usePlaceSidebar(placeId: Ref<string>) {
	const places = usePlacesStore()
	const { showList } = usePlaceNavigation()
	const { deletePlace } = usePlaceDeletion()

	const place = computed<Place | undefined>(() => places.byId[placeId.value])
	const travel = computed(() => places.summaryOf(placeId.value)?.travel ?? null)

	// Always fetched, even when cached: an edit is based on the version it shows.
	watch(placeId, async (id) => {
		try {
			await places.fetchOne(id)
		} catch (error) {
			if (error instanceof ApiError && error.status === NOT_FOUND) {
				// A stale link or a place deleted elsewhere: there is nothing to show.
				showInfo(t('tripbook', 'This place does not exist anymore'))
				await close()
			} else {
				reportError(t('tripbook', 'Could not load the place'), error)
			}
		}
	}, { immediate: true })

	/** Back to the view the sidebar was opened over, with its filters (and map position). */
	function close(): Promise<unknown> {
		return showList()
	}

	// Saves run one after the other: each is based on the version the previous one produced.
	// A save belongs to the place shown when it was asked for, whatever is shown when it runs.
	let lastSave: Promise<void> = Promise.resolve()

	function save(fields: Partial<PlaceFields>): Promise<void> {
		const id = placeId.value
		lastSave = lastSave.then(() => saveNow(id, fields))
		return lastSave
	}

	async function saveNow(id: string, fields: Partial<PlaceFields>): Promise<void> {
		const saved = places.byId[id]
		if (saved === undefined) {
			return
		}
		try {
			await places.update(id, fields, saved.version)
		} catch (error) {
			reportSaveError(t('tripbook', 'Could not save the place'), error, id)
		}
	}

	function remove(): Promise<void> {
		return deletePlace(placeId.value)
	}

	return { place, travel, close, save, remove }
}
