/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Membership } from '../../../src/api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import PlaceCardMenu from '../../../src/components/PlaceCardMenu.vue'
import { createMembership, deleteMembership, listMemberships } from '../../../src/api/memberships.ts'
import { useCollectionsStore } from '../../../src/stores/collections.ts'
import { aCollection } from '../fixtures.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/memberships.ts')
vi.mock('../../../src/stores/stats.ts', () => ({ useStatsStore: () => ({ reload: vi.fn() }) }))

function aMembership(collectionId: string): Membership {
	return { id: `m-${collectionId}`, version: 1, deleted: false, createdAt: '', updatedAt: '', placeId: 'p1', collectionId }
}

function checkboxOf(wrapper: ReturnType<typeof mountMenu>, name: string) {
	const checkbox = wrapper.findAllComponents({ name: 'NcActionCheckbox' }).find((candidate) => candidate.text() === name)
	if (checkbox === undefined) {
		throw new Error(`No checkbox named ${name}`)
	}
	return checkbox
}

async function openMenu(wrapper: ReturnType<typeof mountMenu>): Promise<void> {
	await wrapper.get('button[aria-haspopup="menu"]').trigger('click')
	await flushPromises()
}

function mountMenu() {
	return mount(PlaceCardMenu, { props: { placeId: 'p1' }, global: { stubs: { teleport: true } } })
}

describe('PlaceCardMenu', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		useCollectionsStore().items = [aCollection({ id: 'c1', name: 'Capitals' }), aCollection({ id: 'c2', name: 'Beaches' })]
		vi.mocked(listMemberships).mockResolvedValue([aMembership('c1')])
	})

	it('does not ask for the memberships of the place until the menu is opened', async () => {
		mountMenu()
		await flushPromises()

		expect(listMemberships).not.toHaveBeenCalled()
	})

	it('checks the collections the place is in once opened', async () => {
		const wrapper = mountMenu()

		await openMenu(wrapper)

		expect(listMemberships).toHaveBeenCalledWith({ placeId: 'p1' })
		expect(checkboxOf(wrapper, 'Capitals').props('modelValue')).toBe(true)
		expect(checkboxOf(wrapper, 'Beaches').props('modelValue')).toBe(false)
	})

	it('adds the place to a collection when it is checked', async () => {
		vi.mocked(createMembership).mockResolvedValue(aMembership('c2'))
		const wrapper = mountMenu()
		await openMenu(wrapper)

		checkboxOf(wrapper, 'Beaches').vm.$emit('update:modelValue', true)
		await flushPromises()

		expect(createMembership).toHaveBeenCalledWith('p1', 'c2')
		expect(checkboxOf(wrapper, 'Beaches').props('modelValue')).toBe(true)
	})

	it('removes the place from a collection when it is unchecked', async () => {
		vi.mocked(deleteMembership).mockResolvedValue({ id: 'm-c1' } as never)
		const wrapper = mountMenu()
		await openMenu(wrapper)

		checkboxOf(wrapper, 'Capitals').vm.$emit('update:modelValue', false)
		await flushPromises()

		expect(deleteMembership).toHaveBeenCalledWith('m-c1')
		expect(checkboxOf(wrapper, 'Capitals').props('modelValue')).toBe(false)
	})
})
