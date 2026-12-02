/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PlaceReference } from '../../../src/reference/placeReference.ts'

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import PlaceReferenceCard from '../../../src/reference/PlaceReferenceCard.vue'

function aReference(overrides: Partial<PlaceReference> = {}): PlaceReference {
	return {
		name: 'Hotel Sol',
		locationText: 'Segovia',
		category: 'hotel',
		customCategory: null,
		rating: 4,
		coverUrl: 'https://cloud.example.org/photo/preview',
		driveTime: '1 h 20 min',
		url: 'https://cloud.example.org/apps/tripbook/place/0190a3f2-7c1e-7b52-9d3a-4f6e8a1b2c3d',
		...overrides,
	}
}

describe('PlaceReferenceCard', () => {
	it('links to the place and shows its cover, name, location, drive time, category and rating', () => {
		const wrapper = mount(PlaceReferenceCard, { props: { place: aReference() } })

		expect(wrapper.element.tagName).toBe('A')
		expect(wrapper.attributes('href')).toBe(aReference().url)
		expect(wrapper.find('img').attributes('src')).toBe('https://cloud.example.org/photo/preview')
		expect(wrapper.text()).toContain('Hotel Sol')
		expect(wrapper.text()).toContain('Segovia')
		expect(wrapper.text()).toContain('1 h 20 min')
		expect(wrapper.text()).toContain('Hotel')
		expect(wrapper.find('.rating-stars').attributes('aria-label')).toBe('4 stars')
	})

	it('names a category of the user as the server sent it', () => {
		const customCategory = { name: 'Restaurants', icon: 'silverware-fork-knife', color: 'red' }
		const wrapper = mount(PlaceReferenceCard, { props: { place: aReference({ category: '0190a3f2-7c1e-7b52-9d3a-4f6e8a1b2c3e', customCategory }) } })

		expect(wrapper.find('.category-badge').text()).toBe('Restaurants')
	})

	it('shows an unknown category as general in a preview cached before custom categories', () => {
		const wrapper = mount(PlaceReferenceCard, { props: { place: aReference({ category: '0190a3f2-7c1e-7b52-9d3a-4f6e8a1b2c3e', customCategory: undefined }) } })

		expect(wrapper.find('.category-badge').text()).toBe('General')
	})

	it('shows a placeholder without a cover', () => {
		const wrapper = mount(PlaceReferenceCard, { props: { place: aReference({ coverUrl: null }) } })

		expect(wrapper.find('img').exists()).toBe(false)
		expect(wrapper.find('.place-reference__cover--empty').attributes('aria-hidden')).toBe('true')
	})

	it('leaves out what the place does not have', () => {
		const wrapper = mount(PlaceReferenceCard, { props: { place: aReference({ locationText: null, driveTime: null, rating: null }) } })

		expect(wrapper.findAll('.place-reference__fact')).toHaveLength(0)
		expect(wrapper.find('.rating-stars').exists()).toBe(false)
		expect(wrapper.text()).toContain('Hotel Sol')
	})
})
