/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import AppNavigation from '../../../src/components/AppNavigation.vue'
import CollectionNavigationItem from '../../../src/components/CollectionNavigationItem.vue'
import { listCategories } from '../../../src/api/categories.ts'
import { createCollection, deleteCollection, listCollections } from '../../../src/api/collections.ts'
import { getStats } from '../../../src/api/stats.ts'
import { listTrips } from '../../../src/api/trips.ts'
import { RouteName } from '../../../src/routeNames.ts'
import { routes } from '../../../src/router.ts'
import { useCollectionsStore } from '../../../src/stores/collections.ts'
import { useUiStore } from '../../../src/stores/ui.ts'
import { aCollection, someStats } from '../fixtures.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/categories.ts')
vi.mock('../../../src/api/collections.ts')
vi.mock('../../../src/api/stats.ts')
vi.mock('../../../src/api/trips.ts')

async function mountAt(url: string, component: typeof CollectionNavigationItem | typeof AppNavigation, props = {}) {
	const router = createRouter({ history: createMemoryHistory(), routes })
	router.afterEach((route) => useUiStore().followRoute(route))
	await router.push(url)
	// Where the menus of navigation items open; the navigation provides it.
	document.body.replaceChildren(Object.assign(document.createElement('div'), { id: 'app-navigation-vue' }))
	const wrapper = mount(component, { props, global: { plugins: [router] } })
	await flushPromises()
	return { wrapper, router }
}

/** The menus and dialogs are teleported out of the component, so they are looked up in the page. */
function buttonNamed(name: string): HTMLButtonElement | undefined {
	return [...document.querySelectorAll('button')].find((button) => button.textContent?.trim() === name)
}

/** Opens the item's menu and picks Delete. */
async function askToDelete(wrapper: Awaited<ReturnType<typeof mountAt>>['wrapper']): Promise<void> {
	await wrapper.get('button[aria-haspopup="menu"]').trigger('click')
	await vi.waitFor(() => expect(buttonNamed('Delete')).toBeDefined())
	buttonNamed('Delete')?.click()
	await flushPromises()
}

describe('collection management in the navigation', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		vi.mocked(listTrips).mockResolvedValue([])
		useCollectionsStore().items = [aCollection({ id: 'c1', name: 'Capitals' })]
	})

	it('tells that the places stay when asking to delete a collection', async () => {
		const { wrapper } = await mountAt('/', CollectionNavigationItem, { collection: aCollection({ id: 'c1', name: 'Capitals' }) })

		await askToDelete(wrapper)

		expect(document.body.textContent).toContain('Delete collection “Capitals”?')
		expect(document.body.textContent).toContain('Its places stay in your library.')
		expect(deleteCollection).not.toHaveBeenCalled()
	})

	it('deletes the collection once confirmed, and leaves it when it was open', async () => {
		vi.mocked(deleteCollection).mockResolvedValue({ id: 'c1' } as never)
		const { wrapper, router } = await mountAt('/collection/c1', CollectionNavigationItem, { collection: aCollection({ id: 'c1', name: 'Capitals' }) })

		await askToDelete(wrapper)
		buttonNamed('Delete collection')?.click()
		await flushPromises()

		expect(deleteCollection).toHaveBeenCalledWith('c1')
		expect(useCollectionsStore().items).toEqual([])
		expect(router.currentRoute.value.name).toBe(RouteName.Places)
	})

	it('creates a collection from the new collection item and opens it', async () => {
		vi.mocked(createCollection).mockResolvedValue(aCollection({ id: 'c2', name: 'Beaches' }))
		vi.mocked(listCategories).mockResolvedValue([])
		vi.mocked(listCollections).mockResolvedValue([])
		vi.mocked(getStats).mockResolvedValue(someStats())
		const { wrapper, router } = await mountAt('/', AppNavigation)

		wrapper.getComponent({ name: 'NcAppNavigationNewItem' }).vm.$emit('newItem', ' Beaches ')
		await flushPromises()

		expect(createCollection).toHaveBeenCalledWith({ name: 'Beaches', description: null })
		expect(router.currentRoute.value.params).toEqual({ collectionId: 'c2' })
	})
})
