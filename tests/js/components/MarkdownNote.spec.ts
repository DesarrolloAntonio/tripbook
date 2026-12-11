/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import MarkdownNote from '../../../src/components/MarkdownNote.vue'

describe('MarkdownNote', () => {
	it('shows the quiet add button when empty, saves typed Markdown and clears on blank', async () => {
		const wrapper = mount(MarkdownNote, { props: { value: null, label: 'Trip notes', addLabel: 'Add trip notes' } })

		await wrapper.get('.markdown-note__add').trigger('click')
		await wrapper.get('textarea').setValue('**Ring road**')
		await wrapper.get('form').trigger('submit')

		expect(wrapper.emitted('save')).toEqual([['**Ring road**']])
	})

	it('renders existing Markdown and edits or clears it', async () => {
		const wrapper = mount(MarkdownNote, { props: { value: 'Sunny day', label: 'Day notes', addLabel: 'Add day notes' } })

		expect(wrapper.text()).toContain('Sunny day')
		await wrapper.get('button[aria-label="Edit Day notes"]').trigger('click')
		await wrapper.get('textarea').setValue('   ')
		await wrapper.get('form').trigger('submit')

		expect(wrapper.emitted('save')).toEqual([[null]])
	})

	it('sanitizes hostile HTML and javascript: links in rendered Markdown', () => {
		const hostile = [
			'**Safe heading**',
			'<script>window.__xss = 1</script>',
			'<img src="x" onerror="window.__xss = 2">',
			'<svg onload="window.__xss = 3"></svg>',
			'[Click me](javascript:alert(1))',
			'<a href="javascript:alert(2)" onclick="alert(3)">Evil link</a>',
			'[Safe link](https://example.com)',
		].join('\n\n')

		const wrapper = mount(MarkdownNote, { props: { value: hostile, label: 'Trip notes' } })
		const body = wrapper.get('.markdown-note__body').element

		expect(body.querySelectorAll('script')).toHaveLength(0)
		for (const el of body.querySelectorAll('*')) {
			for (const attr of Array.from(el.attributes)) {
				expect(attr.name.toLowerCase().startsWith('on')).toBe(false)
				if (attr.name.toLowerCase() === 'href' || attr.name.toLowerCase() === 'src') {
					expect(attr.value.trim().toLowerCase().startsWith('javascript:')).toBe(false)
				}
			}
		}
		expect(wrapper.text()).toContain('Safe heading')
		expect(body.querySelector('a[href="https://example.com"]')).not.toBeNull()
	})
})
