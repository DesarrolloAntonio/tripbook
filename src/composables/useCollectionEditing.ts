/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Collection, CollectionFields } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { useRouter } from 'vue-router'
import { reportError, reportSaveError } from '../reportError.ts'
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

	/** Renames the collection to the trimmed `text`; a blank or unchanged name saves nothing. */
	async function rename(collection: Collection, text: string): Promise<void> {
		const name = text.trim()
		if (name !== '' && name !== collection.name) {
			await change(collection, { name })
		}
	}

	/** Sets the trimmed `text` as the description; a blank one removes it. */
	async function describe(collection: Collection, text: string): Promise<void> {
		const trimmed = text.trim()
		const description = trimmed === '' ? null : trimmed
		if (description !== collection.description) {
			await change(collection, { description })
		}
	}

	async function change(collection: Collection, fields: Partial<CollectionFields>): Promise<void> {
		try {
			await collections.update(collection.id, fields, collection.version)
		} catch (error) {
			reportSaveError(t('tripbook', 'Could not save the collection'), error, collection.id)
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

	return { create, rename, describe, remove }
}
