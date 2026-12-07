/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import TripPhotoGrid from '../../../src/components/TripPhotoGrid.vue'
import { aTripPhoto } from '../fixtures.ts'

function photos(count: number) {
	return Array.from({ length: count }, (_, index) => aTripPhoto({ id: `p${index + 1}` }))
}

describe('TripPhotoGrid', () => {
	it('shows every photo when there are up to eight', () => {
		const wrapper = mount(TripPhotoGrid, { props: { photos: photos(8) } })

		expect(wrapper.findAll('.trip-photo-tile')).toHaveLength(8)
		expect(wrapper.find('.trip-photo-grid__more').exists()).toBe(false)
	})

	it('caps long grids to seven photos plus a more tile, expands on click and folds back', async () => {
		const wrapper = mount(TripPhotoGrid, { props: { photos: photos(12) } })

		expect(wrapper.findAll('.trip-photo-tile')).toHaveLength(7)
		const more = wrapper.get('.trip-photo-grid__more')
		expect(more.text()).toContain('+5')
		expect(more.attributes('aria-label')).toBe('Show 5 more photos')

		await more.trigger('click')
		expect(wrapper.findAll('.trip-photo-tile')).toHaveLength(12)
		expect(wrapper.find('.trip-photo-grid__more').exists()).toBe(false)

		await wrapper.get('.trip-photo-grid__fewer').trigger('click')
		expect(wrapper.findAll('.trip-photo-tile')).toHaveLength(7)
		expect(wrapper.find('.trip-photo-grid__more').exists()).toBe(true)
	})

	it('opens any visible photo before and after expanding', async () => {
		const wrapper = mount(TripPhotoGrid, { props: { photos: photos(10) } })

		await wrapper.findAll('.trip-photo-tile')[0]!.trigger('click')
		await wrapper.get('.trip-photo-grid__more').trigger('click')
		await wrapper.findAll('.trip-photo-tile')[9]!.trigger('click')

		expect(wrapper.emitted('open')).toEqual([['p1'], ['p10']])
	})
})
