/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Collection } from '../../../src/api/types.ts'

import { showInfo } from '@nextcloud/dialogs'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import CollectionHeader from '../../../src/components/CollectionHeader.vue'
import { updateCollection } from '../../../src/api/collections.ts'
import { ApiError } from '../../../src/api/http.ts'
import { routes } from '../../../src/router.ts'
import { useCollectionsStore } from '../../../src/stores/collections.ts'
import { aCollection } from '../fixtures.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/collections.ts')

async function mountHeader(collection: Collection) {
	useCollectionsStore().items = [collection]
	const router = createRouter({ history: createMemoryHistory(), routes })
	await router.push('/')
	return mount(CollectionHeader, { props: { collection }, global: { plugins: [router] } })
}

type Header = Awaited<ReturnType<typeof mountHeader>>

async function editField(wrapper: Header, field: string, text: string): Promise<void> {
	await wrapper.get(`button[aria-label="Edit ${field}"]`).trigger('click')
	await wrapper.get('input, textarea').setValue(text)
	await wrapper.get('form').trigger('submit')
	await flushPromises()
}

describe('CollectionHeader', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
	})

	it('shows the name and the description', async () => {
		const wrapper = await mountHeader(aCollection({ name: 'Capitals', description: 'Big cities' }))

		expect(wrapper.get('h2').text()).toBe('Capitals')
		expect(wrapper.text()).toContain('Big cities')
	})

	it('invites to describe a collection without a description', async () => {
		const wrapper = await mountHeader(aCollection({ description: null }))

		expect(wrapper.text()).toContain('No description yet')
	})

	it('renames the collection based on the version it shows', async () => {
		vi.mocked(updateCollection).mockResolvedValue(aCollection({ name: 'Cities', version: 5 }))
		const wrapper = await mountHeader(aCollection({ name: 'Capitals', version: 4 }))

		await editField(wrapper, 'Collection name', '  Cities ')

		expect(updateCollection).toHaveBeenCalledWith('collection-1', { name: 'Cities' }, 4)
	})

	it('drops an edit left open when another collection is shown', async () => {
		const wrapper = await mountHeader(aCollection({ id: 'c1', name: 'Capitals' }))
		await wrapper.get('button[aria-label="Edit Collection name"]').trigger('click')
		await wrapper.get('input').setValue('Draft of the first')

		await wrapper.setProps({ collection: aCollection({ id: 'c2', name: 'Beaches' }) })

		expect(wrapper.find('form').exists()).toBe(false)
		expect(wrapper.get('h2').text()).toBe('Beaches')
	})

	it('keeps the name when it is emptied', async () => {
		const wrapper = await mountHeader(aCollection({ name: 'Capitals' }))

		await editField(wrapper, 'Collection name', '   ')

		expect(updateCollection).not.toHaveBeenCalled()
		expect(wrapper.get('h2').text()).toBe('Capitals')
	})

	it('clears the description when it is emptied', async () => {
		vi.mocked(updateCollection).mockResolvedValue(aCollection({ description: null, version: 2 }))
		const wrapper = await mountHeader(aCollection({ description: 'Big cities' }))

		await editField(wrapper, 'Collection description', '')

		expect(updateCollection).toHaveBeenCalledWith('collection-1', { description: null }, 1)
	})

	it('stops editing on Escape without saving', async () => {
		const wrapper = await mountHeader(aCollection())

		await wrapper.get('button[aria-label="Edit Collection name"]').trigger('click')
		await wrapper.get('form').trigger('keydown.esc')

		expect(wrapper.find('form').exists()).toBe(false)
		expect(updateCollection).not.toHaveBeenCalled()
	})

	it('takes the latest collection when it was changed elsewhere', async () => {
		const latest = aCollection({ name: 'Elsewhere', version: 9 })
		vi.mocked(updateCollection).mockRejectedValue(new ApiError(412, undefined, latest))
		const wrapper = await mountHeader(aCollection({ version: 4 }))

		await editField(wrapper, 'Collection name', 'Mine')

		expect(showInfo).toHaveBeenCalledWith('Updated elsewhere, showing the latest version')
		expect(useCollectionsStore().find('collection-1')?.name).toBe('Elsewhere')
	})
})
