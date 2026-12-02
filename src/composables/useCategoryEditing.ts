/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Category, CategoryFields } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { useRoute, useRouter } from 'vue-router'
import { reportError, reportSaveError } from '../reportError.ts'
import { RouteName } from '../routeNames.ts'
import { useCategoriesStore } from '../stores/categories.ts'
import { usePlacesStore } from '../stores/places.ts'
import { useStatsStore } from '../stores/stats.ts'

/** Creating, changing and deleting the user's categories, telling the user when something fails. */
export function useCategoryEditing() {
	const categories = useCategoriesStore()
	const places = usePlacesStore()
	const stats = useStatsStore()
	const route = useRoute()
	const router = useRouter()

	/** Creates a category (the server picks its icon and color) and shows its places; a blank name creates nothing. */
	async function create(name: string): Promise<void> {
		const trimmed = name.trim()
		if (trimmed === '') {
			return
		}
		try {
			const created = await categories.create(trimmed)
			await router.push({ name: RouteName.Places, query: { category: created.id } })
		} catch (error) {
			reportError(t('tripbook', 'Could not create the category'), error)
		}
	}

	/** Saves the fields that differ from the category's. */
	async function change(category: Category, fields: CategoryFields): Promise<void> {
		const changed = Object.fromEntries(Object.entries(fields).filter(([key, value]) => category[key as keyof CategoryFields] !== value))
		if (Object.keys(changed).length === 0) {
			return
		}
		try {
			await categories.update(category.id, changed, category.version)
		} catch (error) {
			reportSaveError(t('tripbook', 'Could not save the category'), error, category.id)
		}
	}

	/** Deletes the category, whose places the server moves to General, and stops filtering by it. */
	async function remove(category: Category): Promise<void> {
		try {
			await categories.remove(category.id)
		} catch (error) {
			reportError(t('tripbook', 'Could not delete the category'), error)
			return
		}
		if (route.query.category === category.id) {
			await router.push({ query: { ...route.query, category: undefined } })
		}
		await Promise.all([stats.reload(), places.reloadAfterCategoryRemoved(category.id)])
	}

	return { create, change, remove }
}
