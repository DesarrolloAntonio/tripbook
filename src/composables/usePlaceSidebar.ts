/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Ref } from 'vue'
import type { Place, PlaceFields } from '../api/types.ts'

import { showInfo, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ApiError, conflictingEntity, NOT_FOUND } from '../api/http.ts'
import { reportError } from '../reportError.ts'
import { RouteName } from '../routeNames.ts'
import { usePlacesStore } from '../stores/places.ts'
import { useUiStore } from '../stores/ui.ts'

/** What the place sidebar does with the place it shows: load, save a change, delete, close. */
export function usePlaceSidebar(placeId: Ref<string>) {
	const places = usePlacesStore()
	const ui = useUiStore()
	const route = useRoute()
	const router = useRouter()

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
		const name = ui.view === 'map' ? RouteName.Map : RouteName.Places
		return router.push({ name, query: route.query })
	}

	// Saves run one after the other: each is based on the version the previous one produced.
	let lastSave: Promise<void> = Promise.resolve()

	function save(fields: Partial<PlaceFields>): Promise<void> {
		lastSave = lastSave.then(() => saveNow(fields))
		return lastSave
	}

	async function saveNow(fields: Partial<PlaceFields>): Promise<void> {
		if (place.value === undefined) {
			return
		}
		const { id, version } = place.value
		try {
			await places.update(id, fields, version)
		} catch (error) {
			// The store already holds the server's version of a conflicting place.
			if (conflictingEntity<Place>(error, id) === undefined) {
				reportError(t('tripbook', 'Could not save the place'), error)
			} else {
				showInfo(t('tripbook', 'Updated elsewhere, showing the latest version'))
			}
		}
	}

	async function remove(): Promise<void> {
		try {
			await places.remove(placeId.value)
		} catch (error) {
			reportError(t('tripbook', 'Could not delete the place'), error)
			return
		}
		showSuccess(t('tripbook', 'Place deleted'))
		await close()
	}

	return { place, travel, close, save, remove }
}
