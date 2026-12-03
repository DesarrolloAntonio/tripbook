/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Membership, PlaceSummary } from '../../../src/api/types.ts'

import { showSuccess } from '@nextcloud/dialogs'
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import PlaceCardMenu from '../../../src/components/PlaceCardMenu.vue'
import { createMembership, deleteMembership, listMemberships } from '../../../src/api/memberships.ts'
import { deletePlace, updatePlace } from '../../../src/api/places.ts'
import { RouteName } from '../../../src/routeNames.ts'
import { routes } from '../../../src/router.ts'
import { useCollectionsStore } from '../../../src/stores/collections.ts'
import { useUiStore } from '../../../src/stores/ui.ts'
import { clickInBody } from '../bodyPopups.ts'
import { aCollection, aPlace, aSummary } from '../fixtures.ts'

// Menus open in the body: a menu left by an earlier test would be clicked instead.
enableAutoUnmount(afterEach)

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/memberships.ts')
vi.mock('../../../src/api/places.ts')
vi.mock('../../../src/stores/stats.ts', () => ({ useStatsStore: () => ({ reload: vi.fn() }) }))
vi.mock('../../../src/stores/tags.ts', () => ({ useTagsStore: () => ({ reload: vi.fn() }) }))

function aMembership(collectionId: string): Membership {
	return { id: `m-${collectionId}`, version: 1, deleted: false, createdAt: '', updatedAt: '', placeId: 'p1', collectionId }
}

type Wrapper = Awaited<ReturnType<typeof mountMenu>>['wrapper']

function checkboxOf(wrapper: Wrapper, name: string) {
	const checkbox = wrapper.findAllComponents({ name: 'NcActionCheckbox' }).find((candidate) => candidate.text() === name)
	if (checkbox === undefined) {
		throw new Error(`No checkbox named ${name}`)
	}
	return checkbox
}

async function openMenu(wrapper: Wrapper): Promise<void> {
	await wrapper.get('button[aria-haspopup="menu"]').trigger('click')
	await flushPromises()
}

async function mountMenu(place: PlaceSummary = aSummary({ id: 'p1', name: 'Cascada' }), url = '/?category=hotel') {
	const router = createRouter({ history: createMemoryHistory(), routes })
	router.afterEach((route) => useUiStore().followRoute(route))
	await router.push(url)
	const wrapper = mount(PlaceCardMenu, { props: { place }, global: { plugins: [router], stubs: { teleport: true } } })
	await flushPromises()
	return { wrapper, router }
}

describe('PlaceCardMenu', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		useCollectionsStore().items = [aCollection({ id: 'c1', name: 'Capitals' }), aCollection({ id: 'c2', name: 'Beaches' })]
		vi.mocked(listMemberships).mockResolvedValue([aMembership('c1')])
	})

	it('names the place it acts on', async () => {
		const { wrapper } = await mountMenu()

		expect(wrapper.get('button[aria-haspopup="menu"]').attributes('aria-label')).toBe('Actions for Cascada')
	})

	it('does not ask for the memberships of the place until the menu is opened', async () => {
		await mountMenu()

		expect(listMemberships).not.toHaveBeenCalled()
	})

	it('checks the collections the place is in once opened', async () => {
		const { wrapper } = await mountMenu()

		await openMenu(wrapper)

		expect(listMemberships).toHaveBeenCalledWith({ placeId: 'p1' })
		expect(checkboxOf(wrapper, 'Capitals').props('modelValue')).toBe(true)
		expect(checkboxOf(wrapper, 'Beaches').props('modelValue')).toBe(false)
	})

	it('adds the place to a collection when it is checked', async () => {
		vi.mocked(createMembership).mockResolvedValue(aMembership('c2'))
		const { wrapper } = await mountMenu()
		await openMenu(wrapper)

		checkboxOf(wrapper, 'Beaches').vm.$emit('update:modelValue', true)
		await flushPromises()

		expect(createMembership).toHaveBeenCalledWith('p1', 'c2')
		expect(checkboxOf(wrapper, 'Beaches').props('modelValue')).toBe(true)
	})

	it('removes the place from a collection when it is unchecked', async () => {
		vi.mocked(deleteMembership).mockResolvedValue({ id: 'm-c1' } as never)
		const { wrapper } = await mountMenu()
		await openMenu(wrapper)

		checkboxOf(wrapper, 'Capitals').vm.$emit('update:modelValue', false)
		await flushPromises()

		expect(deleteMembership).toHaveBeenCalledWith('m-c1')
		expect(checkboxOf(wrapper, 'Capitals').props('modelValue')).toBe(false)
	})

	it('marks a planned place as visited, based on its version', async () => {
		vi.mocked(updatePlace).mockResolvedValue(aPlace({ id: 'p1', version: 4, status: 'visited' }))
		const { wrapper } = await mountMenu(aSummary({ id: 'p1', version: 3, status: 'planned' }))
		await openMenu(wrapper)

		await clickInBody('menuitem', 'Mark as visited')

		expect(updatePlace).toHaveBeenCalledWith('p1', { status: 'visited' }, 3)
	})

	it('marks a visited place as planned', async () => {
		vi.mocked(updatePlace).mockResolvedValue(aPlace({ id: 'p1', version: 4 }))
		const { wrapper } = await mountMenu(aSummary({ id: 'p1', version: 3, status: 'visited' }))
		await openMenu(wrapper)

		await clickInBody('menuitem', 'Mark as planned')

		expect(updatePlace).toHaveBeenCalledWith('p1', { status: 'planned' }, 3)
	})

	it('opens the edit form over the same view, keeping the filters', async () => {
		const { wrapper, router } = await mountMenu()
		await openMenu(wrapper)

		await clickInBody('menuitem', 'Edit')

		expect(router.currentRoute.value.name).toBe(RouteName.EditPlace)
		expect(router.currentRoute.value.params.id).toBe('p1')
		expect(router.currentRoute.value.query).toEqual({ category: 'hotel' })
	})

	it('asks before deleting, then deletes and stays on the list', async () => {
		vi.mocked(deletePlace).mockResolvedValue({ id: 'p1', version: 2 })
		const { wrapper, router } = await mountMenu()
		await openMenu(wrapper)

		await clickInBody('menuitem', 'Delete')
		expect(deletePlace).not.toHaveBeenCalled()
		await vi.waitFor(() => expect(wrapper.text()).toContain('Delete “Cascada”? This cannot be undone.'))
		const confirm = wrapper.findAll('button').find((button) => button.text() === 'Delete' && button.attributes('role') !== 'menuitem')
		await confirm?.trigger('click')
		await flushPromises()

		expect(deletePlace).toHaveBeenCalledWith('p1')
		expect(showSuccess).toHaveBeenCalledWith('Place deleted')
		expect(router.currentRoute.value.name).toBe(RouteName.Places)
	})

	it('closes the sidebar of the place it deletes', async () => {
		vi.mocked(deletePlace).mockResolvedValue({ id: 'p1', version: 2 })
		const { wrapper, router } = await mountMenu(undefined, '/place/p1?category=hotel')
		await openMenu(wrapper)

		await clickInBody('menuitem', 'Delete')
		await vi.waitFor(() => expect(wrapper.text()).toContain('This cannot be undone'))
		const confirm = wrapper.findAll('button').find((button) => button.text() === 'Delete' && button.attributes('role') !== 'menuitem')
		await confirm?.trigger('click')
		await flushPromises()

		expect(router.currentRoute.value.name).toBe(RouteName.Places)
		expect(router.currentRoute.value.query).toEqual({ category: 'hotel' })
	})
})
