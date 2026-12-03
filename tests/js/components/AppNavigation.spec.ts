/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import AppNavigation from '../../../src/components/AppNavigation.vue'
import { listCategories } from '../../../src/api/categories.ts'
import { listCollections } from '../../../src/api/collections.ts'
import { getStats } from '../../../src/api/stats.ts'
import { listTrips } from '../../../src/api/trips.ts'
import { routes } from '../../../src/router.ts'
import { aCollection, someStats } from '../fixtures.ts'

vi.mock('../../../src/api/stats.ts')
vi.mock('../../../src/api/categories.ts')
vi.mock('../../../src/api/collections.ts')
vi.mock('../../../src/api/trips.ts')

async function mountNavigation(path = '/') {
	const router = createRouter({ history: createMemoryHistory(), routes })
	await router.push(path)
	const wrapper = mount(AppNavigation, { global: { plugins: [router] } })
	await flushPromises()
	return wrapper
}

function itemNamed(wrapper: Awaited<ReturnType<typeof mountNavigation>>, name: string) {
	const item = wrapper.findAll('li').find((li) => {
		const label = li.find('.app-navigation-entry__name')
		return label.exists() && label.text() === name
	})
	if (item === undefined) {
		throw new Error(`No navigation item named ${name}`)
	}
	return item
}

describe('AppNavigation', () => {
	beforeEach(() => {
		vi.mocked(listTrips).mockResolvedValue([])
		setActivePinia(createPinia())
		vi.mocked(getStats).mockResolvedValue(someStats())
		vi.mocked(listCategories).mockResolvedValue([])
		vi.mocked(listCollections).mockResolvedValue([aCollection({ id: 'collection-1', name: 'Capitals' })])
	})

	it('shows the library counters from the stats', async () => {
		const wrapper = await mountNavigation()

		expect(itemNamed(wrapper, 'All places').text()).toContain('12')
		expect(itemNamed(wrapper, 'Planned').text()).toContain('8')
		expect(itemNamed(wrapper, 'Visited').text()).toContain('4')
	})

	it('shows a counter per collection and per category', async () => {
		const wrapper = await mountNavigation()

		expect(itemNamed(wrapper, 'Capitals').text()).toContain('5')
		expect(itemNamed(wrapper, 'Hotels').text()).toContain('3')
		expect(itemNamed(wrapper, 'Tours').text()).not.toMatch(/\d/)
	})

	it('marks the item of the current filter as active', async () => {
		const wrapper = await mountNavigation()

		await itemNamed(wrapper, 'Visited').find('a').trigger('click')
		await flushPromises()

		expect(itemNamed(wrapper, 'Visited').find('a').attributes('aria-current')).toBe('page')
		expect(itemNamed(wrapper, 'All places').find('a').attributes('aria-current')).toBeUndefined()
	})

	it('keeps the item of the grid active while a place is edited over it', async () => {
		const wrapper = await mountNavigation('/place/place-1/edit?status=visited')

		expect(itemNamed(wrapper, 'Visited').find('a').attributes('aria-current')).toBe('page')
	})
})
