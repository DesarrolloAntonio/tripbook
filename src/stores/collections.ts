/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Collection, CollectionFields } from '../api/types.ts'

import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { createCollection, deleteCollection, listCollections, updateCollection } from '../api/collections.ts'
import { ApiError, conflictingEntity, NOT_FOUND } from '../api/http.ts'

/** All the user's collections, sorted by name. */
export const useCollectionsStore = defineStore('collections', () => {
	const items = ref<Collection[]>([])

	const sorted = computed(() => [...items.value].sort((a, b) => a.name.localeCompare(b.name)))

	function find(id: string): Collection | undefined {
		return items.value.find((collection) => collection.id === id)
	}

	async function load(): Promise<void> {
		items.value = await listCollections()
	}

	async function create(fields: CollectionFields): Promise<Collection> {
		const created = await createCollection(fields)
		items.value = [...items.value, created]
		return created
	}

	/**
	 * Saves the given fields based on the version last loaded. On a 412 the store takes the
	 * server's collection (so a retry is based on it) and rethrows.
	 */
	async function update(id: string, fields: Partial<CollectionFields>): Promise<Collection> {
		const current = find(id)
		if (current === undefined) {
			throw new ApiError(NOT_FOUND, `Unknown collection ${id}`)
		}
		try {
			const updated = await updateCollection(id, fields, current.version)
			replace(updated)
			return updated
		} catch (error) {
			const latest = conflictingEntity<Collection>(error, id)
			if (latest !== undefined) {
				replace(latest)
			}
			throw error
		}
	}

	/** Deletes the collection and its memberships; its places stay. */
	async function remove(id: string): Promise<void> {
		await deleteCollection(id)
		items.value = items.value.filter((collection) => collection.id !== id)
	}

	function replace(collection: Collection): void {
		items.value = items.value.map((item) => item.id === collection.id ? collection : item)
	}

	return { items, sorted, find, load, create, update, remove }
})
