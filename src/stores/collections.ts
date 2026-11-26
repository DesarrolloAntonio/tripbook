/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Collection, CollectionFields } from '../api/types.ts'

import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { createCollection, deleteCollection, listCollections, updateCollection } from '../api/collections.ts'
import { useStatsStore } from './stats.ts'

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

	/** Saves the given fields based on the version last loaded; a 412 ApiError carries the current collection. */
	async function update(id: string, fields: Partial<CollectionFields>): Promise<Collection> {
		const current = find(id)
		if (current === undefined) {
			throw new Error(`Unknown collection ${id}`)
		}
		const updated = await updateCollection(id, fields, current.version)
		items.value = items.value.map((collection) => collection.id === id ? updated : collection)
		return updated
	}

	/** Deletes the collection and its memberships; its places stay. */
	async function remove(id: string): Promise<void> {
		await deleteCollection(id)
		items.value = items.value.filter((collection) => collection.id !== id)
		void useStatsStore().reload()
	}

	return { items, sorted, find, load, create, update, remove }
})
