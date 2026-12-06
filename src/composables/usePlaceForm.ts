/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Place, PlaceSummary } from '../api/types.ts'
import type { PlaceDraft } from '../models/placeDraft.ts'
import type { FieldErrors } from '../models/placeFieldErrors.ts'

import { computed, ref } from 'vue'
import { t } from '../l10n.ts'
import { emptyDraft, fieldsOf, fillBlankFields } from '../models/placeDraft.ts'
import { fieldErrorsOf } from '../models/placeFieldErrors.ts'
import { reportError } from '../reportError.ts'
import { usePlacesStore } from '../stores/places.ts'
import { useUiStore } from '../stores/ui.ts'
import { useDuplicateCheck } from './useDuplicateCheck.ts'
import { useMembershipDraft } from './useMembershipDraft.ts'
import { usePhotoUpload } from './usePhotoUpload.ts'
import { usePlaceAutofill } from './usePlaceAutofill.ts'
import { usePlaceConflict } from './usePlaceConflict.ts'
import { usePlaceNavigation } from './usePlaceNavigation.ts'
import { useStopOrigin } from './useStopOrigin.ts'
import { useUnsavedChangesGuard } from './useUnsavedChangesGuard.ts'

/**
 * The create / edit form of a place (`placeId` null creates one): its draft, the chosen
 * collections and photos, saving them in that order, and field errors from the API. Photos
 * wait for a new place to be saved; an existing place gets them at once. A saved place opens
 * in the sidebar; closing goes back, after asking when that would lose changes. A new place
 * made from a stop of a trip starts with what the stop tells, and goes back to the trip.
 */
export function usePlaceForm(placeId: string | null) {
	const places = usePlacesStore()
	const ui = useUiStore()
	const navigation = usePlaceNavigation()
	// A new place created from a collection starts in it.
	const memberships = useMembershipDraft(placeId === null && ui.collectionId !== null ? [ui.collectionId] : [])
	const stopOrigin = placeId === null ? useStopOrigin() : null
	const draft = ref<PlaceDraft>({ ...emptyDraft(), ...stopOrigin?.draft })
	const edit = usePlaceConflict(draft)
	// Every photo write stamps the place with a new version: the edit moves onto it.
	const photos = usePhotoUpload(placeId ?? undefined, () => edit.catchUp(placeId))
	const autofill = usePlaceAutofill(draft, fillBlanks)
	const unsaved = useUnsavedChangesGuard(() => edit.hasChanges() || photos.pending.value.length > 0 || autofill.photos.selected.value.length > 0)
	const errors = ref<FieldErrors>({})
	const loading = ref(placeId !== null)
	const saving = ref(false)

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

	/** Loads the place to edit; a place that cannot be loaded closes the form. */
	async function load(): Promise<void> {
		if (placeId === null) {
			return
		}
		try {
			edit.adopt(await places.fetchOne(placeId))
		} catch (error) {
			reportError(t('tripbook', 'Could not load the place'), error)
			await close()
			return
		}
		await memberships.load(placeId)
		loading.value = false
	}

	function savePlace(): Promise<Place> {
		const fields = fieldsOf(draft.value)
		return placeId === null ? places.create(fields) : places.update(placeId, fields, edit.version())
	}

	/** Saves the place, then its collections and photos, uploaded and imported (those report their own failures). */
	async function submit(): Promise<void> {
		if (saving.value) {
			return
		}
		saving.value = true
		errors.value = {}
		try {
			const saved = await savePlace()
			await memberships.save(saved.id)
			await photos.flush(saved.id)
			await autofill.photos.importInto(saved.id)
			if (isNew) {
				await relist()
			}
			unsaved.release()
			await (stopOrigin?.placeSaved(saved.id) ?? navigation.showPlace(saved.id))
		} catch (error) {
			handleSaveFailure(error)
		} finally {
			saving.value = false
		}
	}

	function handleSaveFailure(error: unknown): void {
		if (edit.detect(error, placeId)) {
			return
		}
		const messages = fieldErrorsOf(error)
		if (Object.keys(messages).length > 0) {
			errors.value = messages
			return
		}
		reportError(t('tripbook', 'Could not save the place'), error)
	}

	/** The new place may match the filter of the grid or of the map. */
	async function relist(): Promise<void> {
		try {
			await places.relist()
		} catch (error) {
			reportError(t('tripbook', 'Could not load the places'), error)
		}
	}

	/** After a 412: drops the local edits and shows the server's place. */
	async function reloadConflict(): Promise<void> {
		const latest = edit.reload()
		if (latest !== null) {
			errors.value = {}
			await memberships.load(latest.id)
		}
	}

	/** After a 412: saves the local changes onto the server's place. */
	async function overwriteConflict(): Promise<void> {
		if (edit.overwrite()) {
			await submit()
		}
	}

	/** Back to the sidebar of the edited place; for a new one, to the trip it was made from or to the list. */
	function close(): Promise<unknown> {
		if (placeId !== null) {
			return navigation.showPlace(placeId)
		}
		return stopOrigin?.leave() ?? navigation.showList()
	}

	return {
		isNew,
		draft,
		errors,
		loading,
		saving,
		duplicates,
		conflict: edit.conflict,
		unsaved,
		collectionIds: memberships.selectedIds,
		collectionsEditable: memberships.editable,
		pendingPhotos: photos.pending,
		uploads: photos.uploads,
		addPhotos: photos.enqueue,
		autofill,
		change,
		fillBlanks,
		load,
		submit,
		reloadConflict,
		overwriteConflict,
		close,
	}
}
