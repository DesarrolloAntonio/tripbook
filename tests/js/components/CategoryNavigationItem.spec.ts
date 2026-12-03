/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import AppNavigation from '../../../src/components/AppNavigation.vue'
import CategoryNavigationItem from '../../../src/components/CategoryNavigationItem.vue'
import { createCategory, deleteCategory, listCategories, updateCategory } from '../../../src/api/categories.ts'
import { listCollections } from '../../../src/api/collections.ts'
import { listPlaces } from '../../../src/api/places.ts'
import { getStats } from '../../../src/api/stats.ts'
import { listTrips } from '../../../src/api/trips.ts'
import { routes } from '../../../src/router.ts'
import { useCategoriesStore } from '../../../src/stores/categories.ts'
import { useUiStore } from '../../../src/stores/ui.ts'
import { bodyElement, clickInBody } from '../bodyPopups.ts'
import { aCategory, someStats } from '../fixtures.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/categories.ts')
vi.mock('../../../src/api/collections.ts')
vi.mock('../../../src/api/places.ts')
vi.mock('../../../src/api/stats.ts')
vi.mock('../../../src/api/trips.ts')

const VIEWPOINTS = aCategory({ id: '019a7c1e-6000-7000-8000-000000000001', name: 'Viewpoints', icon: 'binoculars', color: 'teal', version: 3 })

async function mountAt(url: string, component: typeof CategoryNavigationItem | typeof AppNavigation, props = {}) {
	const router = createRouter({ history: createMemoryHistory(), routes })
	router.afterEach((route) => useUiStore().followRoute(route))
	await router.push(url)
	// Where the menus of navigation items open; the navigation provides it.
	document.body.replaceChildren(Object.assign(document.createElement('div'), { id: 'app-navigation-vue' }))
	const wrapper = mount(component, { props, global: { plugins: [router] } })
	await flushPromises()
	return { wrapper, router }
}

/** Dialog buttons are teleported out of the component, so they are looked up in the page. */
function buttonNamed(name: string): HTMLButtonElement | undefined {
	return [...document.querySelectorAll('button')].find((button) => button.textContent?.trim() === name)
}

async function pickFromMenu(wrapper: Awaited<ReturnType<typeof mountAt>>['wrapper'], label: string): Promise<void> {
	await wrapper.get('button[aria-haspopup="menu"]').trigger('click')
	await clickInBody('menuitem', label)
}

// A component left mounted would keep reacting, and its pending steps land in the next test's stores.
enableAutoUnmount(afterEach)

describe('category management in the navigation', () => {
	beforeEach(() => {
		vi.mocked(listTrips).mockResolvedValue([])
		setActivePinia(createPinia())
		vi.resetAllMocks()
		useCategoriesStore().items = [VIEWPOINTS]
		vi.mocked(getStats).mockResolvedValue(someStats())
	})

	it('filters the places by the category and shows its count', async () => {
		const { wrapper } = await mountAt('/', CategoryNavigationItem, { category: VIEWPOINTS, count: 4 })

		expect(wrapper.find('a').attributes('href')).toContain(`category=${VIEWPOINTS.id}`)
		expect(wrapper.text()).toContain('Viewpoints')
		expect(wrapper.text()).toContain('4')
	})

	it('tells that the places move to General when asking to delete a category', async () => {
		const { wrapper } = await mountAt('/', CategoryNavigationItem, { category: VIEWPOINTS })

		await pickFromMenu(wrapper, 'Delete')

		await vi.waitFor(() => expect(document.body.textContent).toContain('Delete category “Viewpoints”?'))
		expect(document.body.textContent).toContain('Its places move to General.')
		expect(deleteCategory).not.toHaveBeenCalled()
	})

	it('deletes the category once confirmed, stops filtering by it and reads the places again', async () => {
		vi.mocked(deleteCategory).mockResolvedValue({ id: VIEWPOINTS.id, version: 9 })
		vi.mocked(listPlaces).mockResolvedValue({ items: [], hiddenNoTravel: 0 })
		const { wrapper, router } = await mountAt(`/?category=${VIEWPOINTS.id}&status=planned`, CategoryNavigationItem, { category: VIEWPOINTS })

		await pickFromMenu(wrapper, 'Delete')
		await vi.waitFor(() => expect(buttonNamed('Delete category')).toBeDefined())
		buttonNamed('Delete category')?.click()

		// Waits for the whole deletion: a step still running would land in the next test's stores.
		await vi.waitFor(() => {
			expect(router.currentRoute.value.query).toEqual({ status: 'planned' })
			expect(getStats).toHaveBeenCalled()
		})
		expect(deleteCategory).toHaveBeenCalledWith(VIEWPOINTS.id)
		expect(useCategoriesStore().items).toEqual([])
	})

	it('edits the name, icon and color in a dialog and saves only what changed', async () => {
		vi.mocked(updateCategory).mockResolvedValue({ ...VIEWPOINTS, icon: 'camera', color: 'red', version: 4 })
		const { wrapper } = await mountAt('/', CategoryNavigationItem, { category: VIEWPOINTS })

		await pickFromMenu(wrapper, 'Edit')
		const camera = await bodyElement<HTMLInputElement>('input[type="radio"][aria-label="Photography"]')
		expect(document.querySelector<HTMLInputElement>('input[type="radio"][aria-label="Viewpoint"]')?.checked).toBe(true)
		camera.click()
		;(await bodyElement<HTMLInputElement>('input[type="radio"][aria-label="Red"]')).click()
		await flushPromises()
		buttonNamed('Save')?.click()

		await vi.waitFor(() => expect(useCategoriesStore().find(VIEWPOINTS.id)).toMatchObject({ icon: 'camera', color: 'red' }))
		expect(updateCategory).toHaveBeenCalledWith(VIEWPOINTS.id, { icon: 'camera', color: 'red' }, 3)
	})

	it('creates a category from the new category item and shows its places', async () => {
		vi.mocked(createCategory).mockResolvedValue(aCategory({ id: '019a7c1e-6000-7000-8000-000000000002', name: 'Bars' }))
		vi.mocked(listCategories).mockResolvedValue([])
		vi.mocked(listCollections).mockResolvedValue([])
		const { wrapper, router } = await mountAt('/', AppNavigation)

		await wrapper.findAll('.app-navigation-entry__name').find((name) => name.text() === 'New category')?.trigger('click')
		const name = await bodyElement<HTMLInputElement>('.category-edit input[type="text"]')
		name.value = ' Bars '
		name.dispatchEvent(new Event('input'))
		await flushPromises()
		buttonNamed('Create')?.click()

		await vi.waitFor(() => expect(router.currentRoute.value.query).toEqual({ category: '019a7c1e-6000-7000-8000-000000000002' }))
		expect(createCategory).toHaveBeenCalledWith({ name: 'Bars', icon: 'map-marker', color: 'blue' })
	})

	it('lists the built-in categories and then the user\'s own', async () => {
		vi.mocked(listCategories).mockResolvedValue([VIEWPOINTS])
		vi.mocked(listCollections).mockResolvedValue([])
		const { wrapper } = await mountAt('/', AppNavigation)

		const names = wrapper.findAll('.app-navigation-entry__name').map((name) => name.text())
		expect(names.slice(names.indexOf('General'), names.indexOf('Viewpoints') + 1)).toEqual(['General', 'Places', 'Hotels', 'Tours', 'Routes', 'Viewpoints'])
	})
})
