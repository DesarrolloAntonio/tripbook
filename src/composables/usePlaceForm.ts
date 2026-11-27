/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Place, PlaceSummary } from '../api/types.ts'
import type { PlaceDraft } from '../models/placeDraft.ts'
import type { FieldErrors } from '../models/placeFieldErrors.ts'

import { t } from '@nextcloud/l10n'
import { computed, ref, shallowRef } from 'vue'
import { ApiError, conflictingEntity } from '../api/http.ts'
import { draftOf, emptyDraft, fieldsOf, fillBlankFields } from '../models/placeDraft.ts'
import { fieldErrorMessages } from '../models/placeFieldErrors.ts'
import { reportError } from '../reportError.ts'
import { usePlacesStore } from '../stores/places.ts'
import { useUiStore } from '../stores/ui.ts'
import { useDuplicateCheck } from './useDuplicateCheck.ts'
import { useMembershipDraft } from './useMembershipDraft.ts'
import { usePhotoUpload } from './usePhotoUpload.ts'
import { usePlaceNavigation } from './usePlaceNavigation.ts'

/**
 * The create / edit form of a place (`placeId` null creates one): its draft, the chosen
 * collections and pending photos, saving them in that order, field errors from the API and the
 * "changed elsewhere" choice after a 412. A saved place opens in the sidebar; closing goes back.
 */
export function usePlaceForm(placeId: string | null) {
	const places = usePlacesStore()
	const ui = useUiStore()
	const navigation = usePlaceNavigation()
	const memberships = useMembershipDraft()
	const photos = usePhotoUpload()

	const draft = ref<PlaceDraft>(emptyDraft())
	const errors = ref<FieldErrors>({})
	const loading = ref(placeId !== null)
	const saving = ref(false)
	/** The server's place after a 412, until the user reloads it or overwrites it. */
	const conflict = shallowRef<Place | null>(null)
	// The version the edit is based on, sent as If-Match.
	let baseVersion = 0

	const isNew = placeId === null
	// Only a new place can duplicate an existing one.
	const duplicates = isNew
		? useDuplicateCheck(() => draft.value.name, () => draft.value.latitude, () => draft.value.longitude).matches
		: computed<PlaceSummary[]>(() => [])

	function change(patch: Partial<PlaceDraft>): void {
		draft.value = { ...draft.value, ...patch }
	}

	/** Takes suggestions (e.g. autofill) only into the fields the user left blank. */
	function fillBlanks(values: Partial<PlaceDraft>): void {
		draft.value = fillBlankFields(draft.value, values)
	}

	function adopt(place: Place): void {
		draft.value = draftOf(place)
		baseVersion = place.version
		errors.value = {}
	}

	/** Loads the place to edit; a place that cannot be loaded closes the form. */
	async function load(): Promise<void> {
		if (placeId === null) {
			return
		}
		try {
			adopt(await places.fetchOne(placeId))
		} catch (error) {
			reportError(t('tripbook', 'Could not load the place'), error)
			await close()
			return
		}
		await loadMemberships(placeId)
		loading.value = false
	}

	async function loadMemberships(id: string): Promise<void> {
		try {
			await memberships.load(id)
		} catch (error) {
			reportError(t('tripbook', 'Could not load the collections of the place'), error)
		}
	}

	function savePlace(): Promise<Place> {
		const fields = fieldsOf(draft.value)
		return placeId === null ? places.create(fields) : places.update(placeId, fields, baseVersion)
	}

	/** Saves the place, then its collections and photos (those report their own failures). */
	async function submit(): Promise<void> {
		saving.value = true
		errors.value = {}
		let saved: Place
		try {
			saved = await savePlace()
		} catch (error) {
			handleSaveFailure(error)
			return
		} finally {
			saving.value = false
		}
		await memberships.save(saved.id)
		await photos.flush(saved.id)
		if (isNew) {
			await relist()
		}
		await navigation.showPlace(saved.id)
	}

	function handleSaveFailure(error: unknown): void {
		const latest = placeId === null ? undefined : conflictingEntity<Place>(error, placeId)
		if (latest !== undefined) {
			conflict.value = latest
			return
		}
		const messages = error instanceof ApiError && error.errors ? fieldErrorMessages(error.errors) : {}
		if (Object.keys(messages).length > 0) {
			errors.value = messages
			return
		}
		reportError(t('tripbook', 'Could not save the place'), error)
	}

	/** The new place may match the filter of the view under the form. */
	async function relist(): Promise<void> {
		try {
			await places.relist(ui.view)
		} catch (error) {
			reportError(t('tripbook', 'Could not load the places'), error)
		}
	}

	/** After a 412: drops the local edits and shows the server's place. */
	async function reloadConflict(): Promise<void> {
		const latest = conflict.value
		if (latest === null) {
			return
		}
		conflict.value = null
		adopt(latest)
		await loadMemberships(latest.id)
	}

	/** After a 412: saves the local edits over the server's place. */
	function overwriteConflict(): Promise<void> {
		if (conflict.value === null) {
			return Promise.resolve()
		}
		baseVersion = conflict.value.version
		conflict.value = null
		return submit()
	}

	/** Back to the sidebar of the edited place, or to the list for a new one. */
	function close(): Promise<unknown> {
		return placeId === null ? navigation.showList() : navigation.showPlace(placeId)
	}

	return {
		isNew,
		draft,
		errors,
		loading,
		saving,
		conflict,
		duplicates,
		collectionIds: memberships.selectedIds,
		pendingPhotos: photos.pending,
		uploads: photos.uploads,
		addPhotos: photos.enqueue,
		change,
		fillBlanks,
		load,
		submit,
		reloadConflict,
		overwriteConflict,
		close,
	}
}
