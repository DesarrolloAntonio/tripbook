/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Collection, CollectionFields } from '../api/types.ts'

import { showInfo } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { useRouter } from 'vue-router'
import { conflictingEntity } from '../api/http.ts'
import { reportError } from '../reportError.ts'
import { RouteName } from '../routeNames.ts'
import { useCollectionsStore } from '../stores/collections.ts'
import { useUiStore } from '../stores/ui.ts'

/** Creating, changing and deleting collections, telling the user when something fails. */
export function useCollectionEditing() {
	const collections = useCollectionsStore()
	const router = useRouter()
	const ui = useUiStore()

	/** Creates a collection and opens it; a blank name creates nothing. */
	async function create(name: string): Promise<void> {
		const trimmed = name.trim()
		if (trimmed === '') {
			return
		}
		try {
			const created = await collections.create({ name: trimmed, description: null })
			await router.push({ name: RouteName.Collection, params: { collectionId: created.id } })
		} catch (error) {
			reportError(t('tripbook', 'Could not create the collection'), error)
		}
	}

	/** Saves the changed fields; on a conflict the store already took the server's collection. */
	async function change(collection: Collection, fields: Partial<CollectionFields>): Promise<void> {
		try {
			await collections.update(collection.id, fields)
		} catch (error) {
			if (conflictingEntity<Collection>(error, collection.id) === undefined) {
				reportError(t('tripbook', 'Could not save the collection'), error)
			} else {
				showInfo(t('tripbook', 'Updated elsewhere, showing the latest version'))
			}
		}
	}

	/** Deletes the collection (its places stay); leaves it when it is the one being viewed. */
	async function remove(collection: Collection): Promise<void> {
		try {
			await collections.remove(collection.id)
		} catch (error) {
			reportError(t('tripbook', 'Could not delete the collection'), error)
			return
		}
		if (ui.collectionId === collection.id) {
			await router.push({ name: RouteName.Places })
		}
	}

	return { create, change, remove }
}
