/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PlaceSummary } from '../../../src/api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import PlaceCard from '../../../src/components/PlaceCard.vue'
import { routes } from '../../../src/router.ts'
import { useUiStore } from '../../../src/stores/ui.ts'
import { aSummary } from '../fixtures.ts'

async function mountCard(place: PlaceSummary, homeSet = true) {
	const router = createRouter({ history: createMemoryHistory(), routes })
	await router.push('/?category=hotel')
	const wrapper = mount(PlaceCard, { props: { place, homeSet }, global: { plugins: [router] } })
	await flushPromises()
	return wrapper
}

describe('PlaceCard', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
	})

	it('shows the drive time and distance', async () => {
		const wrapper = await mountCard(aSummary({ travel: { durationS: 6000, distanceM: 132400, status: 'ok' } }))

		expect(wrapper.text()).toContain('1 h 40 min · 132 km')
	})

	it.each([
		['pending', 'Computing drive time…'],
		['failed', 'No route'],
	] as const)('shows the %s travel status', async (status, text) => {
		const wrapper = await mountCard(aSummary({ travel: { durationS: null, distanceM: null, status } }))

		expect(wrapper.text()).toContain(text)
	})

	it('names the category of the place in the singular', async () => {
		const wrapper = await mountCard(aSummary({ category: 'route' }))

		expect(wrapper.text()).toContain('Route')
		expect(wrapper.text()).not.toContain('Routes')
	})

	it('asks to set the home when there is none', async () => {
		const wrapper = await mountCard(aSummary({ travel: null }), false)

		expect(wrapper.text()).toContain('Set your home to see drive times')
	})

	it('shows a lazy cover preview', async () => {
		const wrapper = await mountCard(aSummary({ coverPhotoId: 'photo-1' }))

		const image = wrapper.find('img')
		expect(image.attributes('src')).toContain('/photos/photo-1/preview?x=400&y=300')
		expect(image.attributes('loading')).toBe('lazy')
	})

	it('shows a labelled placeholder without a cover', async () => {
		const wrapper = await mountCard(aSummary({ coverPhotoId: null }))

		expect(wrapper.find('img').exists()).toBe(false)
		expect(wrapper.find('[role="img"][aria-label="No photo"]').exists()).toBe(true)
	})

	it('shows at most three tags and the number of the others', async () => {
		const wrapper = await mountCard(aSummary({ tags: ['alpha', 'beta', 'gamma', 'delta', 'epsilon'] }))

		expect(wrapper.text()).toContain('gamma')
		expect(wrapper.text()).not.toContain('delta')
		expect(wrapper.text()).toContain('+2')
	})

	it('links to the place and keeps the filters of the URL', async () => {
		const wrapper = await mountCard(aSummary({ id: 'place-7' }))

		expect(wrapper.find('a').attributes('href')).toBe('/place/place-7?category=hotel')
	})

	it('links to the place over the collection it is listed in', async () => {
		const router = createRouter({ history: createMemoryHistory(), routes })
		router.afterEach((route) => useUiStore().followRoute(route))
		await router.push('/collection/c1?status=planned')
		const wrapper = mount(PlaceCard, { props: { place: aSummary({ id: 'place-7' }), homeSet: true }, global: { plugins: [router] } })
		await flushPromises()

		expect(wrapper.find('a').attributes('href')).toBe('/collection/c1/place/place-7?status=planned')
	})
})
