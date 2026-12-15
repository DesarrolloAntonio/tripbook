/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import PlacesBanner from '../../../src/components/PlacesBanner.vue'
import { SLIDE_INTERVAL_MS } from '../../../src/composables/useSlideshow.ts'
import { routes } from '../../../src/router.ts'

const PLACES = [
	{ id: 'a', name: 'Hallstatt', coverPhotoId: 'photo-a' },
	{ id: 'b', name: 'Lake Bled', coverPhotoId: 'photo-b' },
	{ id: 'c', name: 'Colosseum', coverPhotoId: 'photo-c' },
]

function mountBanner(places = PLACES) {
	const router = createRouter({ history: createMemoryHistory(), routes })
	return mount(PlacesBanner, {
		props: { places, placeCount: 12, collectionCount: 3 },
		global: { plugins: [router] },
	})
}

const creditOf = (wrapper: ReturnType<typeof mountBanner>) => wrapper.find('.places-banner__credit').text()
const currentImage = (wrapper: ReturnType<typeof mountBanner>) => wrapper.find('.places-banner__image--current').attributes('src')

describe('PlacesBanner', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.useFakeTimers()
	})

	afterEach(() => {
		vi.useRealTimers()
	})

	it('shows the counters and the first cover with its place', () => {
		const wrapper = mountBanner()

		expect(wrapper.text()).toContain('Your next adventures')
		expect(wrapper.text()).toContain('12 places in 3 collections')
		expect(creditOf(wrapper)).toBe('Hallstatt')
		expect(currentImage(wrapper)).toContain('/photos/photo-a/preview')
	})

	it('moves to the next cover on its own and wraps around', async () => {
		const wrapper = mountBanner()

		await vi.advanceTimersByTimeAsync(SLIDE_INTERVAL_MS)
		expect(creditOf(wrapper)).toBe('Lake Bled')
		expect(currentImage(wrapper)).toContain('/photos/photo-b/preview')

		await vi.advanceTimersByTimeAsync(SLIDE_INTERVAL_MS * 2)
		expect(creditOf(wrapper)).toBe('Hallstatt')
	})

	it('holds while the pointer is over it', async () => {
		const wrapper = mountBanner()

		await wrapper.trigger('mouseenter')
		await vi.advanceTimersByTimeAsync(SLIDE_INTERVAL_MS * 2)
		expect(creditOf(wrapper)).toBe('Hallstatt')

		await wrapper.trigger('mouseleave')
		await vi.advanceTimersByTimeAsync(SLIDE_INTERVAL_MS)
		expect(creditOf(wrapper)).toBe('Lake Bled')
	})

	it('announces the place to screen readers only while the user is the one changing it', async () => {
		const wrapper = mountBanner()
		const announcing = () => wrapper.get('.places-banner__credit').attributes('aria-live')
		await vi.advanceTimersByTimeAsync(0)
		expect(announcing()).toBe('off')

		await wrapper.trigger('focusin')
		expect(announcing()).toBe('polite')

		await wrapper.trigger('focusout')
		expect(announcing()).toBe('off')
	})

	it('jumps to a cover from its dot', async () => {
		const wrapper = mountBanner()

		const dot = wrapper.find('button[aria-label="Show Colosseum"]')
		await dot.trigger('click')

		expect(creditOf(wrapper)).toBe('Colosseum')
		expect(dot.attributes('aria-current')).toBe('true')
	})

	it('loads only the covers shown so far and the next one', () => {
		const wrapper = mountBanner()

		expect(wrapper.findAll('.places-banner__image')).toHaveLength(2)
	})

	it('has no dots for a single cover', () => {
		const wrapper = mountBanner(PLACES.slice(0, 1))

		expect(wrapper.find('.places-banner__dots').exists()).toBe(false)
	})

	it('shows planned count when some places are already visited and switches heading when all are visited', () => {
		const router = createRouter({ history: createMemoryHistory(), routes })
		const partial = mount(PlacesBanner, {
			props: { places: PLACES, placeCount: 12, plannedCount: 4, collectionCount: 3 },
			global: { plugins: [router] },
		})
		expect(partial.text()).toContain('Your next adventures')
		expect(partial.text()).toContain('4 to visit · 12 places in 3 collections')

		const allVisited = mount(PlacesBanner, {
			props: { places: PLACES, placeCount: 12, plannedCount: 0, collectionCount: 3 },
			global: { plugins: [router] },
		})
		expect(allVisited.text()).toContain('Your travel library')
		expect(allVisited.text()).toContain('12 places in 3 collections')
	})

	it('pauses and resumes automatic rotation from the pause button', async () => {
		const wrapper = mountBanner()

		const pauseBtn = wrapper.get('button[aria-label="Pause slideshow"]')
		await pauseBtn.trigger('click')
		await vi.advanceTimersByTimeAsync(SLIDE_INTERVAL_MS * 2)
		expect(creditOf(wrapper)).toBe('Hallstatt')

		const resumeBtn = wrapper.get('button[aria-label="Resume slideshow"]')
		await resumeBtn.trigger('click')
		await vi.advanceTimersByTimeAsync(SLIDE_INTERVAL_MS)
		expect(creditOf(wrapper)).toBe('Lake Bled')
	})
})
