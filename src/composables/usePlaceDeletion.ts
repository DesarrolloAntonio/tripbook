/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { reportError } from '../reportError.ts'
import { usePlacesStore } from '../stores/places.ts'
import { useUiStore } from '../stores/ui.ts'
import { usePlaceNavigation } from './usePlaceNavigation.ts'

/** Deletes a place (already confirmed) from the sidebar or from its card. */
export function usePlaceDeletion() {
	const places = usePlacesStore()
	const ui = useUiStore()
	const { showList } = usePlaceNavigation()

	/** The sidebar of a deleted place would have nothing to show, so it closes. */
	async function deletePlace(id: string): Promise<void> {
		try {
			await places.remove(id)
		} catch (error) {
			reportError(t('tripbook', 'Could not delete the place'), error)
			return
		}
		showSuccess(t('tripbook', 'Place deleted'))
		if (ui.sidebarPlaceId === id) {
			await showList()
		}
	}

	return { deletePlace }
}
