/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PageConfig } from '../../../src/api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import EditStopDialog from '../../../src/components/EditStopDialog.vue'
import LocationPicker from '../../../src/components/LocationPicker.vue'
import { aStop } from '../fixtures.ts'

vi.mock('@nextcloud/initial-state', () => ({ loadState: () => ({ mapStyleUrl: '', searchAsYouType: true }) satisfies Partial<PageConfig> }))

function buttonNamed(name: string): HTMLButtonElement | undefined {
	return [...document.querySelectorAll('button')].find((candidate) => candidate.textContent?.trim() === name)
}

describe('EditStopDialog', () => {
	beforeEach(() => {
		document.body.replaceChildren()
		setActivePinia(createPinia())
	})

	it('updates the date and coordinates of a planned stop', async () => {
		const stop = aStop({ id: 's1', date: '2026-07-13', latitude: 47.8, longitude: 13.0 })
		const wrapper = mount(EditStopDialog, {
			props: { open: true, stop, hasPhotos: false },
			global: { stubs: { MapCanvas: true } },
			attachTo: document.body,
		})
		await flushPromises()

		const dateInput = document.querySelector<HTMLInputElement>('input[type="date"]')!
		dateInput.value = '2026-07-15'
		dateInput.dispatchEvent(new Event('input'))
		wrapper.findComponent(LocationPicker).vm.$emit('pick', { lat: 47.2692, lon: 11.4041 })
		await flushPromises()

		buttonNamed('Save')?.click()
		await flushPromises()

		expect(wrapper.emitted('save')).toEqual([['s1', { date: '2026-07-15', latitude: 47.2692, longitude: 11.4041 }]])
		wrapper.unmount()
	})
})
