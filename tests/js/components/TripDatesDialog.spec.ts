/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import TripDatesDialog from '../../../src/components/TripDatesDialog.vue'

function buttonNamed(name: string): HTMLButtonElement | undefined {
	return [...document.querySelectorAll('button')].find((candidate) => candidate.textContent?.trim() === name)
}

describe('TripDatesDialog', () => {
	beforeEach(() => {
		document.body.replaceChildren()
	})

	it('validates the range and emits the saved dates', async () => {
		const wrapper = mount(TripDatesDialog, {
			props: { open: true, startDate: '2026-08-12', endDate: '2026-08-15' },
			attachTo: document.body,
		})
		await flushPromises()

		const [start, end] = [...document.querySelectorAll<HTMLInputElement>('input[type="date"]')]
		start!.value = '2026-08-20'
		start!.dispatchEvent(new Event('input'))
		await flushPromises()
		expect(buttonNamed('Save')?.disabled).toBe(true)
		expect(document.body.textContent).toContain('End date cannot be before start date.')

		end!.value = '2026-08-22'
		end!.dispatchEvent(new Event('input'))
		await flushPromises()
		expect(buttonNamed('Save')?.disabled).toBe(false)

		buttonNamed('Save')?.click()
		await flushPromises()
		expect(wrapper.emitted('save')).toEqual([['2026-08-20', '2026-08-22']])

		buttonNamed('Clear dates')?.click()
		await flushPromises()
		expect(wrapper.emitted('save')?.at(-1)).toEqual([null, null])
		wrapper.unmount()
	})

	it('explains automatic photo dates when empty and closes on Escape', async () => {
		const wrapper = mount(TripDatesDialog, {
			props: { open: true, startDate: null, endDate: null, inferredRange: { start: '2026-07-10', end: '2026-07-13' } },
			attachTo: document.body,
		})
		await flushPromises()

		expect(document.body.textContent).toContain('Currently automatic from photos:')
		window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
		await flushPromises()
		expect(wrapper.emitted('update:open')).toEqual([[false]])
		wrapper.unmount()
	})
})
