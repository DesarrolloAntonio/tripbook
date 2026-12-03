/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import DescriptionField from '../../../src/components/DescriptionField.vue'

function rowsFor(text: string): string | undefined {
	return mount(DescriptionField, { props: { modelValue: text } }).get('textarea').attributes('rows')
}

describe('DescriptionField', () => {
	it('has room for a few lines even when empty', () => {
		expect(rowsFor('')).toBe('6')
	})

	it('grows with the text, counting wrapped lines', () => {
		expect(rowsFor(Array.from({ length: 9 }, (_, index) => `Line ${index}`).join('\n'))).toBe('10')
		expect(rowsFor('x'.repeat(900))).toBe('11')
	})

	it('stops growing at a limit; the text then scrolls', () => {
		expect(rowsFor('line\n'.repeat(100))).toBe('16')
	})
})
