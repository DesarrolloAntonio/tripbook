/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PhotoSuggestion } from '../api/types.ts'

import { n } from '@nextcloud/l10n'
import { ref } from 'vue'
import { importPhoto } from '../api/photos.ts'
import { reportError } from '../reportError.ts'

/** Photos the autofill found, of which the user picks the ones to import into the new place. */
export function usePhotoSuggestions() {
	const suggestions = ref<PhotoSuggestion[]>([])
	// By full URL, which identifies a suggestion.
	const selected = ref<string[]>([])

	/** Replaces the suggestions; nothing is selected until the user chooses. */
	function offer(found: PhotoSuggestion[]): void {
		suggestions.value = found
		selected.value = []
	}

	function select(fullUrl: string, chosen: boolean): void {
		const others = selected.value.filter((url) => url !== fullUrl)
		selected.value = chosen ? [...others, fullUrl] : others
	}

	/** Imports the selected suggestions into the saved place `placeId`, in the order they were offered. */
	async function importInto(placeId: string): Promise<void> {
		const chosen = suggestions.value.filter((suggestion) => selected.value.includes(suggestion.fullUrl))
		const failures: unknown[] = []
		for (const suggestion of chosen) {
			try {
				await importPhoto(placeId, suggestion)
			} catch (error) {
				failures.push(error)
			}
		}
		if (failures.length > 0) {
			reportError(n('tripbook', 'Could not import %n photo', 'Could not import %n photos', failures.length), failures)
		}
	}

	return { suggestions, selected, offer, select, importInto }
}
