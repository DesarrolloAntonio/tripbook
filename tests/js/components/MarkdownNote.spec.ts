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
})
