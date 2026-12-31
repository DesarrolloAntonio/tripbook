/*!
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
import { useStatsStore } from '../../../src/stores/stats.ts'
import { aSummary } from '../fixtures.ts'

vi.mock('../../../src/api/places.ts')
vi.mock('../../../src/api/tags.ts')

const CONFIG: PageConfig = {
	mapStyleUrl: 'https://tiles.openfreemap.org/styles/liberty',
	autofillEnabled: false,
	aiAvailable: false,
	homeSet: false,
	searchAsYouType: true,
	donationUrl: 'https://example.org/donate',
	repositoryUrl: 'https://example.org/repo',
	documentationUrl: 'https://example.org/docs',
	version: '1.2.3',
	photosEnabled: false,
	heicPreviews: true,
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
		const importButton = buttonNamed(wrapper, 'Import')
		expect(importButton).toBeDefined()
		expect(importButton!.attributes('title')).toBe('Import places')
	})

	it('removes a filter from the URL when its chip is closed', async () => {
		vi.mocked(listPlaces).mockResolvedValue({ items: [aSummary()], hiddenNoTravel: 0 })

		const { wrapper, router } = await mountView('/?category=hotel&status=visited')
		await flushPromises()
		await wrapper.find('.active-filters button').trigger('click')
		await flushPromises()

		expect(router.currentRoute.value.query).toEqual({ status: 'visited' })
	})

	describe('banner', () => {
		const withCover = aSummary({ id: 'covered', name: 'Hallstatt', coverPhotoId: 'photo-1' })

		beforeEach(() => {
			useStatsStore().stats = { all: 12, planned: 5, visited: 7, categories: {}, collections: {} }
		})

		it('shows a cover of the places with the counters over the unfiltered grid', async () => {
			vi.mocked(listPlaces).mockResolvedValue({ items: [aSummary({ coverPhotoId: null }), withCover], hiddenNoTravel: 0 })

			const { wrapper } = await mountView()
			await flushPromises()

			const banner = wrapper.find('.places-banner')
			expect(banner.text()).toContain('Your next adventures')
			expect(banner.text()).toContain('12 places in 0 collections')
			expect(banner.find('img').attributes('src')).toContain('/photos/photo-1/preview')
			expect(banner.find('a').text()).toBe('Hallstatt')
		})

		it('is left out when the grid is filtered', async () => {
			vi.mocked(listPlaces).mockResolvedValue({ items: [withCover], hiddenNoTravel: 0 })

			const { wrapper } = await mountView('/?status=visited')
			await flushPromises()

			expect(wrapper.find('.places-banner').exists()).toBe(false)
		})

		it('is left out when no place has a cover', async () => {
			vi.mocked(listPlaces).mockResolvedValue({ items: [aSummary({ coverPhotoId: null })], hiddenNoTravel: 0 })

			const { wrapper } = await mountView()
			await flushPromises()

			expect(wrapper.find('.places-banner').exists()).toBe(false)
		})
	})
})
