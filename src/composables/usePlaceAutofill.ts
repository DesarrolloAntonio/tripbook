/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Ref } from 'vue'
import type { AutofillDraft } from '../api/types.ts'
import type { FilledField } from '../models/autofillDraft.ts'
import type { PlaceDraft } from '../models/placeDraft.ts'

import { ref } from 'vue'
import { filledFieldsOf, placeValuesOf } from '../models/autofillDraft.ts'
import { changedFields } from '../models/placeDraft.ts'
import { useAutofill } from './useAutofill.ts'
import { usePhotoSuggestions } from './usePhotoSuggestions.ts'

/**
 * Fills the form's blank fields from the web (never what the user entered) and offers the photos
 * found. `fillBlanks` changes `draft`; the chosen photos are imported with `photos.importInto`
 * once the place is saved.
 */
export function usePlaceAutofill(draft: Ref<PlaceDraft>, fillBlanks: (values: Partial<PlaceDraft>) => void) {
	const photos = usePhotoSuggestions()
	const filled = ref<FilledField[]>([])
	const autofill = useAutofill(apply)

	function apply(found: AutofillDraft): void {
		const before = draft.value
		fillBlanks(placeValuesOf(found))
		filled.value = filledFieldsOf(Object.keys(changedFields(draft.value, before)) as Array<keyof PlaceDraft>, found)
		photos.offer(found.photoSuggestions)
	}

	return { ...autofill, filled, photos }
}
