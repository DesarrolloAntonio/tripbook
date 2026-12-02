/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Category, CategoryFields, CategoryKey } from '../api/types.ts'
import type { CategoryLook } from '../models/category.ts'

import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { createCategory, deleteCategory, listCategories, updateCategory } from '../api/categories.ts'
import { conflictingEntity } from '../api/http.ts'
import { categoryLook } from '../models/category.ts'
import { CATEGORY_COLORS } from '../utils/mapColors.ts'

/** The user's own categories, sorted by name; the built-in ones are fixed (models/category.ts). */
export const useCategoriesStore = defineStore('categories', () => {
	const items = ref<Category[]>([])

	const sorted = computed(() => [...items.value].sort((a, b) => a.name.localeCompare(b.name)))

	function find(id: string): Category | undefined {
		return items.value.find((category) => category.id === id)
	}

	/** How the category of a place is named and drawn: the one place that tells built-in and custom categories apart. */
	function lookOf(key: CategoryKey): CategoryLook {
		return categoryLook(key, find(key))
	}

	async function load(): Promise<void> {
		items.value = await listCategories()
	}

	async function create(fields: CategoryFields): Promise<Category> {
		const created = await createCategory(fields)
		items.value = [...items.value, created]
		return created
	}

	/**
	 * Saves the given fields based on `version`. On a 412 the store takes the server's
	 * category (so the next edit is based on it) and rethrows.
	 */
	async function update(id: string, fields: Partial<CategoryFields>, version: number): Promise<Category> {
		try {
			const updated = await updateCategory(id, fields, version)
			replace(updated)
			return updated
		} catch (error) {
			const latest = conflictingEntity<Category>(error, id)
			if (latest !== undefined) {
				replace(latest)
			}
			throw error
		}
	}

	/** Deletes the category; the server moves its places to the general category. */
	async function remove(id: string): Promise<void> {
		await deleteCategory(id)
		items.value = items.value.filter((category) => category.id !== id)
	}

	function replace(category: Category): void {
		items.value = items.value.map((item) => item.id === category.id ? category : item)
	}

	/** The color for a new category: the first of the palette that no category has yet, so that they look apart. */
	function unusedColor(): string {
		const used = new Set(items.value.map(({ color }) => color))
		// Once all are taken, they repeat in turn. The palette is never empty (img/category-styles.json).
		return CATEGORY_COLORS.find((color) => !used.has(color)) ?? CATEGORY_COLORS[items.value.length % CATEGORY_COLORS.length] as string
	}

	return { items, sorted, find, lookOf, unusedColor, load, create, update, remove }
})
