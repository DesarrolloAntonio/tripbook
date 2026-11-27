/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import CoverOverlay from '../../../src/components/CoverOverlay.vue'

describe('CoverOverlay', () => {
	it('renders the media with the top and bottom content over it', () => {
		const wrapper = mount(CoverOverlay, {
			slots: {
				default: '<img alt="" src="x.jpg">',
				top: '<span>badge</span>',
				bottom: '<h3>Title</h3>',
			},
		})

		expect(wrapper.find('img').exists()).toBe(true)
		expect(wrapper.find('.cover-overlay__top').text()).toBe('badge')
		expect(wrapper.find('.cover-overlay__bottom').text()).toBe('Title')
		expect(wrapper.find('.cover-overlay__shade').exists()).toBe(true)
	})

	it('leaves out the areas it has no content for', () => {
		const wrapper = mount(CoverOverlay, { slots: { default: '<img alt="" src="x.jpg">' } })

		expect(wrapper.find('.cover-overlay__top').exists()).toBe(false)
		expect(wrapper.find('.cover-overlay__bottom').exists()).toBe(false)
	})
})
