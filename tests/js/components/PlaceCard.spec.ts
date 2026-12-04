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
		['failed', 'Drive time not available'],
		['no_route', 'No route by road'],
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

	it('puts only the name over the cover and the location under it', async () => {
		const wrapper = await mountCard(aSummary({ name: 'Cascada', locationText: 'Teruel' }))

		const overlay = wrapper.find('.cover-overlay__bottom')
		expect(overlay.text()).toBe('Cascada')
		expect(wrapper.find('.place-card__body').text()).toContain('Teruel')
	})

	it('puts the actions menu in the corner of the cover', async () => {
		const wrapper = await mountCard(aSummary({ name: 'Cascada' }))

		expect(wrapper.find('.cover-overlay__top .place-card__menu button[aria-label="Actions for Cascada"]').exists()).toBe(true)
	})

	it('marks only visited places', async () => {
		const visited = await mountCard(aSummary({ status: 'visited' }))
		const planned = await mountCard(aSummary({ status: 'planned' }))

		expect(visited.find('.place-card__status').text()).toBe('Visited')
		expect(planned.find('.place-card__status').exists()).toBe(false)
		expect(planned.text()).not.toContain('Planned')
	})

	it('shows the drive time and the stars on one meta line', async () => {
		const wrapper = await mountCard(aSummary({ rating: 4, travel: { durationS: 6000, distanceM: 132400, status: 'ok' } }))

		const meta = wrapper.find('.place-card__meta')
		expect(meta.text()).toContain('1 h 40 min · 132 km')
		expect(meta.find('[role="img"][aria-label="4 stars"]').exists()).toBe(true)
	})

	it('keeps the structure of a card without cover, drive time, rating or tags', async () => {
		const wrapper = await mountCard(aSummary({ coverPhotoId: null, travel: null, rating: null, tags: [] }))

		expect(wrapper.find('.cover-overlay').exists()).toBe(true)
		expect(wrapper.find('.place-card__meta').exists()).toBe(true)
		expect(wrapper.find('.place-card__tags').exists()).toBe(true)
		expect(wrapper.find('li').exists()).toBe(false)
	})

	it('shows the tags as chips', async () => {
		const wrapper = await mountCard(aSummary({ tags: ['alpha', 'beta'] }))

		expect(wrapper.findAll('.place-card__tags li').map((chip) => chip.text())).toEqual(['alpha', 'beta'])
	})

	it('names the hidden tags for assistive technology', async () => {
		const wrapper = await mountCard(aSummary({ tags: ['a', 'b', 'c', 'd', 'e'] }))

		expect(wrapper.find('[aria-label="2 more tags"]').text()).toBe('+2')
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
