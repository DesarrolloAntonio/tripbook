/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import HiddenPhotosDialog from '../../../src/components/HiddenPhotosDialog.vue'
import { aTripPhoto } from '../fixtures.ts'

describe('HiddenPhotosDialog', () => {
	beforeEach(() => {
		document.body.replaceChildren(Object.assign(document.createElement('div'), { id: 'content-vue' }))
	})

	it('lists hidden photos and emits restore when Show again is clicked', async () => {
		const wrapper = mount(HiddenPhotosDialog, {
			props: { open: true, photos: [aTripPhoto({ id: 'h1', hidden: true }), aTripPhoto({ id: 'h2', hidden: true })] },
			attachTo: '#content-vue',
		})

		const buttons = [...document.querySelectorAll('button')].filter((button) => button.textContent?.trim() === 'Show again')
		expect(buttons).toHaveLength(2)
		buttons[0]!.click()

		expect(wrapper.emitted('restore')).toEqual([['h1']])
		wrapper.unmount()
	})
})
