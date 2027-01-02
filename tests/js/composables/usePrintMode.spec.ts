/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { defineComponent } from 'vue'
import { usePrintMode } from '../../../src/composables/usePrintMode.ts'

const Harness = defineComponent({
	setup() {
		return usePrintMode()
	},
	template: '<div :data-printing="String(printing)" />',
})

describe('usePrintMode', () => {
	afterEach(() => {
		vi.restoreAllMocks()
	})

	it('tracks browser beforeprint and afterprint events and cleans up on unmount', async () => {
		const wrapper = mount(Harness)
		expect(wrapper.attributes('data-printing')).toBe('false')

		window.dispatchEvent(new Event('beforeprint'))
		await wrapper.vm.$nextTick()
		expect(wrapper.attributes('data-printing')).toBe('true')

		window.dispatchEvent(new Event('afterprint'))
		await wrapper.vm.$nextTick()
		expect(wrapper.attributes('data-printing')).toBe('false')

		wrapper.unmount()
		window.dispatchEvent(new Event('beforeprint'))
		expect(wrapper.vm.printing).toBe(false)
	})

	it('ignores browser beforeprint events while a dedicated export dossier is being printed', async () => {
		const wrapper = mount(Harness)
		document.body.classList.add('tripbook-printing-dossier')
		try {
			window.dispatchEvent(new Event('beforeprint'))
			await wrapper.vm.$nextTick()
			expect(wrapper.attributes('data-printing')).toBe('false')
		} finally {
			document.body.classList.remove('tripbook-printing-dossier')
		}
		wrapper.unmount()
	})

	it('sets printing true while window.print runs and restores it afterwards', async () => {
		const wrapper = mount(Harness)
		let duringPrint: string | undefined
		const printSpy = vi.spyOn(window, 'print').mockImplementation(() => {
			duringPrint = wrapper.attributes('data-printing')
		})

		await wrapper.vm.printTrip()

		expect(printSpy).toHaveBeenCalledTimes(1)
		expect(duringPrint).toBe('true')
		expect(wrapper.attributes('data-printing')).toBe('false')
		wrapper.unmount()
	})

	it('awaits the optional beforePrint hook before calling window.print', async () => {
		const order: string[] = []
		const WithHook = defineComponent({
			setup() {
				return usePrintMode(async () => {
					order.push('beforePrint')
					await Promise.resolve()
					order.push('beforePrintDone')
				})
			},
			template: '<div />',
		})
		const wrapper = mount(WithHook)
		vi.spyOn(window, 'print').mockImplementation(() => {
			order.push('print')
		})

		await wrapper.vm.printTrip()

		expect(order).toEqual(['beforePrint', 'beforePrintDone', 'print'])
		wrapper.unmount()
	})
})
