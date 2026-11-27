/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PageConfig } from '../../../src/api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import PlacesView from '../../../src/views/PlacesView.vue'
import { listPlaces } from '../../../src/api/places.ts'
import { listTags } from '../../../src/api/tags.ts'
import { routes } from '../../../src/router.ts'
import { aSummary } from '../fixtures.ts'

vi.mock('../../../src/api/places.ts')
vi.mock('../../../src/api/tags.ts')

const CONFIG: PageConfig = {
	mapStyleUrl: 'https://tiles.openfreemap.org/styles/liberty',
	autofillEnabled: false,
	aiAvailable: false,
	homeSet: false,
	donationUrl: 'https://example.org/donate',
	repositoryUrl: 'https://example.org/repo',
	documentationUrl: 'https://example.org/docs',
	version: '1.2.3',
}

/** Renders the page config the way the server does, for `loadState`. */
function provideInitialState(key: string, value: unknown): void {
	const input = document.createElement('input')
	input.type = 'hidden'
	input.id = `initial-state-tripbook-${key}`
	input.value = btoa(JSON.stringify(value))
	document.body.replaceChildren(input)
}

async function mountView(url = '/') {
	const router = createRouter({ history: createMemoryHistory(), routes })
	await router.push(url)
	const wrapper = mount(PlacesView, { global: { plugins: [router] } })
	return { wrapper, router }
}

function buttonNamed(wrapper: Awaited<ReturnType<typeof mountView>>['wrapper'], name: string) {
	return wrapper.findAll('button').find((button) => button.text() === name)
}

describe('PlacesView', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		provideInitialState('config', CONFIG)
		vi.mocked(listTags).mockResolvedValue([])
	})

	it('shows a loading skeleton while the first page loads', async () => {
		vi.mocked(listPlaces).mockReturnValue(new Promise(() => undefined))

		const { wrapper } = await mountView()

		expect(wrapper.find('[aria-busy="true"]').exists()).toBe(true)
		expect(wrapper.text()).not.toContain('No places')
	})

	it('invites to add the first place when there are none', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: [], hiddenNoTravel: 0 })

		const { wrapper } = await mountView()
		await flushPromises()

		expect(wrapper.text()).toContain('No places yet')
		expect(wrapper.find('a[href="/place/new"]').text()).toBe('New place')
	})

	it('offers to clear the filters when nothing matches', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: [], hiddenNoTravel: 0 })

		const { wrapper, router } = await mountView('/?category=hotel&sort=rating')
		await flushPromises()
		expect(wrapper.text()).toContain('No places match your filters')
		await buttonNamed(wrapper, 'Clear filters')?.trigger('click')
		await flushPromises()

		expect(router.currentRoute.value.query).toEqual({ sort: 'rating' })
	})

	it('lists the places as cards', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: [aSummary({ name: 'Eiffel Tower' })], hiddenNoTravel: 0 })

		const { wrapper } = await mountView()
		await flushPromises()

		expect(wrapper.findAll('a[href^="/place/"]')).toHaveLength(1)
		expect(wrapper.text()).toContain('Eiffel Tower')
	})

	it('removes a filter from the URL when its chip is closed', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: [aSummary()], hiddenNoTravel: 0 })

		const { wrapper, router } = await mountView('/?category=hotel&status=visited')
		await flushPromises()
		await wrapper.find('.active-filters button').trigger('click')
		await flushPromises()

		expect(router.currentRoute.value.query).toEqual({ status: 'visited' })
	})
})
