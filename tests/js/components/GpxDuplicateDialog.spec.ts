/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import GpxDuplicateDialog from '../../../src/components/GpxDuplicateDialog.vue'

function buttonNamed(name: string): HTMLButtonElement | undefined {
	return [...document.querySelectorAll('button')].find((button) => button.textContent?.trim() === name)
}

describe('GpxDuplicateDialog', () => {
	afterEach(() => {
		document.body.replaceChildren()
	})

	it('shows the duplicate count and emits addNew, addAll or cancel', async () => {
		const wrapper = mount(GpxDuplicateDialog, {
			attachTo: document.body,
			props: { open: true, duplicateCount: 2, totalCount: 5 },
		})

		expect(document.body.textContent).toContain('2 of these stops are already in the trip')
		expect(document.querySelector('.modal-wrapper--normal')).not.toBeNull()
		expect(document.querySelector('.dialog.gpx-duplicate-dialog')).not.toBeNull()
		const addNew = buttonNamed('Add only new ones')
		const addAll = buttonNamed('Add all')
		const cancel = buttonNamed('Cancel')
		expect(addNew).toBeDefined()
		expect(addAll).toBeDefined()
		expect(cancel).toBeDefined()
		expect(addNew!.disabled).toBe(false)

		addNew!.click()
		expect(wrapper.emitted('addNew')).toHaveLength(1)
		expect(wrapper.emitted('cancel')).toBeUndefined()

		addAll!.click()
		expect(wrapper.emitted('addAll')).toHaveLength(1)

		cancel!.click()
		expect(wrapper.emitted('cancel')).toHaveLength(1)

		wrapper.unmount()
	})

	it('uses singular wording for one duplicate and disables Add only new ones when none are new', () => {
		const wrapper = mount(GpxDuplicateDialog, {
			attachTo: document.body,
			props: { open: true, duplicateCount: 1, totalCount: 1 },
		})

		expect(document.body.textContent).toContain('1 of these stops is already in the trip')
		expect(buttonNamed('Add only new ones')!.disabled).toBe(true)
		expect(buttonNamed('Add all')!.disabled).toBe(false)
		expect(buttonNamed('Cancel')!.disabled).toBe(false)

		wrapper.unmount()
	})
})
