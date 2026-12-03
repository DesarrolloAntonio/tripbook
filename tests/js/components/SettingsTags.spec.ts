/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TagCount } from '../../../src/api/types.ts'

import { showSuccess } from '@nextcloud/dialogs'
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import SettingsTags from '../../../src/components/SettingsTags.vue'
import { listPlaces } from '../../../src/api/places.ts'
import { listTags, removeTag, renameTag } from '../../../src/api/tags.ts'
import { routes } from '../../../src/router.ts'
import { useTagsStore } from '../../../src/stores/tags.ts'

enableAutoUnmount(afterEach)

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/tags.ts')
vi.mock('../../../src/api/places.ts')

const TAGS: TagCount[] = [
	{ tag: 'pueblo-bonito', count: 9 },
	{ tag: 'spa', count: 5 },
	{ tag: 'pueblo bonito', count: 3 },
]

async function mountTags(url = '/') {
	const router = createRouter({ history: createMemoryHistory(), routes })
	await router.push(url)
	useTagsStore().items = TAGS
	const wrapper = mount(SettingsTags, { global: { plugins: [router], stubs: { teleport: true } } })
	await flushPromises()
	return { wrapper, router }
}

function buttonNamed(wrapper: Awaited<ReturnType<typeof mountTags>>['wrapper'], name: string) {
	const button = wrapper.findAll('button').find((candidate) => candidate.attributes('aria-label') === name || candidate.text() === name)
	if (button === undefined) {
		throw new Error(`No button named ${name}`)
	}
	return button
}

describe('SettingsTags', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		vi.mocked(listTags).mockResolvedValue(TAGS)
		vi.mocked(listPlaces).mockResolvedValue({ items: [], hiddenNoTravel: 0 })
	})

	it('lists the tags with the number of places', async () => {
		const { wrapper } = await mountTags()

		const rows = wrapper.findAll('.settings-tags__list li').map((row) => row.text())
		expect(rows).toEqual(['pueblo-bonito9 places', 'spa5 places', 'pueblo bonito3 places'])
	})

	it('finds a tag by part of its name', async () => {
		const { wrapper } = await mountTags()

		await wrapper.get('.settings-tags input').setValue('SP')

		expect(wrapper.findAll('.settings-tags__list li').map((row) => row.text())).toEqual(['spa5 places'])
	})

	it('renames a tag', async () => {
		vi.mocked(renameTag).mockResolvedValue(5)
		const { wrapper } = await mountTags()

		await buttonNamed(wrapper, 'Rename “spa”').trigger('click')
		await wrapper.get('.settings-tags__edit input').setValue('wellness')
		await wrapper.get('.settings-tags__edit').trigger('submit')
		await flushPromises()

		expect(renameTag).toHaveBeenCalledWith('spa', 'wellness')
		expect(showSuccess).toHaveBeenCalledWith('Tag renamed on 5 places')
		expect(listTags).toHaveBeenCalled()
	})

	it('says when the new name merges the tag into another', async () => {
		const { wrapper } = await mountTags()

		await buttonNamed(wrapper, 'Rename “spa”').trigger('click')
		await wrapper.get('.settings-tags__edit input').setValue('Pueblo-Bonito')

		expect(wrapper.get('.settings-tags__edit').text()).toContain('Merges with “pueblo-bonito” (9 places)')
		expect(buttonNamed(wrapper, 'Merge').exists()).toBe(true)
	})

	it('removes a tag once confirmed', async () => {
		vi.mocked(removeTag).mockResolvedValue(5)
		const { wrapper } = await mountTags()

		await buttonNamed(wrapper, 'Remove “spa”').trigger('click')
		await vi.waitFor(() => expect(wrapper.text()).toContain('Remove “spa” from 5 places?'))
		expect(removeTag).not.toHaveBeenCalled()
		await buttonNamed(wrapper, 'Remove').trigger('click')
		await flushPromises()

		expect(removeTag).toHaveBeenCalledWith('spa')
		expect(showSuccess).toHaveBeenCalledWith('Tag removed from 5 places')
	})

	it('merges tags written alike into the most used one', async () => {
		vi.mocked(renameTag).mockResolvedValue(3)
		const { wrapper } = await mountTags()

		expect(wrapper.get('.settings-tags__similar').text()).toContain('pueblo-bonito · pueblo bonito')
		await buttonNamed(wrapper, 'Merge into “pueblo-bonito”').trigger('click')
		await flushPromises()

		expect(renameTag).toHaveBeenCalledWith('pueblo bonito', 'pueblo-bonito')
	})

	it('moves a filter by the renamed tag to its new name', async () => {
		vi.mocked(renameTag).mockResolvedValue(5)
		const { wrapper, router } = await mountTags('/?tag=SPA&status=planned')

		await buttonNamed(wrapper, 'Rename “spa”').trigger('click')
		await wrapper.get('.settings-tags__edit input').setValue('wellness')
		await wrapper.get('.settings-tags__edit').trigger('submit')
		await flushPromises()

		expect(router.currentRoute.value.query).toEqual({ tag: 'wellness', status: 'planned' })
	})

	it('drops a filter by the removed tag', async () => {
		vi.mocked(removeTag).mockResolvedValue(5)
		const { wrapper, router } = await mountTags('/?tag=spa')

		await buttonNamed(wrapper, 'Remove “spa”').trigger('click')
		await vi.waitFor(() => expect(wrapper.text()).toContain('Remove “spa” from 5 places?'))
		await buttonNamed(wrapper, 'Remove').trigger('click')
		await flushPromises()

		expect(router.currentRoute.value.query).toEqual({})
	})
})
