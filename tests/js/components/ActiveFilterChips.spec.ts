/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it } from 'vitest'
import ActiveFilterChips from '../../../src/components/ActiveFilterChips.vue'
import { useCollectionsStore } from '../../../src/stores/collections.ts'
import { aCollection } from '../fixtures.ts'

describe('ActiveFilterChips', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		useCollectionsStore().items = [aCollection({ id: 'collection-1', name: 'Capitals' })]
	})

	it('shows nothing without filters', () => {
		const wrapper = mount(ActiveFilterChips, { props: { filter: { sort: 'rating' } } })

		expect(wrapper.find('li').exists()).toBe(false)
	})

	it('shows one chip per active filter and one chip per tag', () => {
		const wrapper = mount(ActiveFilterChips, {
			props: { filter: { category: 'hotel', status: 'visited', minRating: 4, maxDriveSeconds: 7200, collection: 'collection-1', tags: ['spa', 'kids'], search: 'old' } },
		})

		expect(wrapper.findAll('li').map((item) => item.text())).toEqual([
			'“old”',
			'Hotels',
			'Visited',
			'4 stars or more',
			'spa',
			'kids',
			'Capitals',
			'Up to 2 h',
		])
	})

	it('emits the key of a removed filter and the tag value when removing one tag', async () => {
		const wrapper = mount(ActiveFilterChips, { props: { filter: { category: 'hotel', tags: ['spa', 'kids'] } } })
		const buttons = wrapper.findAll('button')

		await buttons[0]!.trigger('click')
		await buttons[1]!.trigger('click')

		expect(wrapper.emitted('remove')).toEqual([['category'], ['tags', 'spa']])
	})
})
