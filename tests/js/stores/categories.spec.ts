/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mdiCastle, mdiMapMarkerOutline, mdiSilverwareForkKnife } from '@mdi/js'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createCategory, deleteCategory, listCategories, updateCategory } from '../../../src/api/categories.ts'
import { ApiError } from '../../../src/api/http.ts'
import { useCategoriesStore } from '../../../src/stores/categories.ts'
import { aCategory } from '../fixtures.ts'

vi.mock('../../../src/api/categories.ts')

async function loadedStore() {
	vi.mocked(listCategories).mockResolvedValue([
		aCategory({ id: 'k1', name: 'Viewpoints', icon: 'binoculars', color: 'teal', version: 4 }),
		aCategory({ id: 'k2', name: 'Restaurants', version: 2 }),
	])
	const categories = useCategoriesStore()
	await categories.load()
	return categories
}

describe('categories store', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
	})

	it('sorts the categories by name', async () => {
		const categories = await loadedStore()

		expect(categories.sorted.map((category) => category.name)).toEqual(['Restaurants', 'Viewpoints'])
	})

	it('names and draws a built-in category', async () => {
		const categories = await loadedStore()

		expect(categories.lookOf('place')).toEqual({ label: 'Place', plural: 'Places', iconPath: mdiCastle, markerImage: 'place', color: null, builtIn: true })
	})

	it('names and draws a category of the user by its id', async () => {
		const categories = await loadedStore()

		expect(categories.lookOf('k2')).toEqual({ label: 'Restaurants', plural: 'Restaurants', iconPath: mdiSilverwareForkKnife, markerImage: 'custom-silverware-fork-knife', color: 'red', builtIn: false })
	})

	it('shows a category it does not know as general, as the server moves the places of a deleted one there', async () => {
		const categories = await loadedStore()

		expect(categories.lookOf('gone')).toMatchObject({ label: 'General', iconPath: mdiMapMarkerOutline, builtIn: true })
	})

	it('creates a category with the server defaults', async () => {
		vi.mocked(createCategory).mockResolvedValue(aCategory({ id: 'k3', name: 'Bars', icon: 'map-marker', color: 'blue' }))
		const categories = await loadedStore()

		await categories.create('Bars')

		expect(createCategory).toHaveBeenCalledWith({ name: 'Bars' })
		expect(categories.find('k3')?.name).toBe('Bars')
	})

	it('updates based on the given version and takes the server category on a conflict', async () => {
		vi.mocked(updateCategory).mockResolvedValueOnce(aCategory({ id: 'k1', name: 'Views', version: 5 }))
		const categories = await loadedStore()

		await categories.update('k1', { name: 'Views' }, 4)
		expect(updateCategory).toHaveBeenCalledWith('k1', { name: 'Views' }, 4)
		expect(categories.find('k1')).toMatchObject({ name: 'Views', version: 5 })

		const latest = aCategory({ id: 'k1', name: 'Renamed elsewhere', version: 7 })
		vi.mocked(updateCategory).mockRejectedValueOnce(new ApiError(412, undefined, latest))
		await expect(categories.update('k1', { color: 'pink' }, 5)).rejects.toMatchObject({ status: 412 })
		expect(categories.find('k1')).toEqual(latest)
	})

	it('forgets a removed category', async () => {
		vi.mocked(deleteCategory).mockResolvedValue({ id: 'k1', version: 5 })
		const categories = await loadedStore()

		await categories.remove('k1')

		expect(categories.items.map((category) => category.id)).toEqual(['k2'])
	})
})
