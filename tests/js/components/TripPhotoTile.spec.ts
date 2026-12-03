/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import TripPhotoTile from '../../../src/components/TripPhotoTile.vue'
import { aTripPhoto } from '../fixtures.ts'

describe('TripPhotoTile', () => {
	it('shows a lazy preview of the photo and opens it on click', async () => {
		const wrapper = mount(TripPhotoTile, { props: { photo: aTripPhoto({ id: 'p1' }) } })

		const image = wrapper.get('img')
		expect(image.attributes('src')).toContain('/trip-photos/p1/preview')
		expect(image.attributes('loading')).toBe('lazy')
		await wrapper.get('button').trigger('click')
		expect(wrapper.emitted('open')).toEqual([['p1']])
	})

	it('shows a placeholder when the file has no preview', async () => {
		const wrapper = mount(TripPhotoTile, { props: { photo: aTripPhoto() } })

		await wrapper.get('img').trigger('error')

		expect(wrapper.find('img').exists()).toBe(false)
		expect(wrapper.find('.trip-photo-tile__missing').exists()).toBe(true)
	})
})
