/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PageConfig } from '../../../src/api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import AddStopDialog from '../../../src/components/AddStopDialog.vue'
import LocationPicker from '../../../src/components/LocationPicker.vue'
import { listPlaces } from '../../../src/api/places.ts'
import { aPlace } from '../fixtures.ts'

vi.mock('@nextcloud/initial-state', () => ({ loadState: () => ({ mapStyleUrl: '', searchAsYouType: true }) satisfies Partial<PageConfig> }))
vi.mock('../../../src/api/places.ts')

function buttonNamed(name: string): HTMLButtonElement {
	const button = [...document.querySelectorAll('button')].find((candidate) => candidate.textContent?.trim() === name)
	if (button === undefined) {
		throw new Error(`No button named ${name}`)
	}
	return button
}

describe('AddStopDialog', () => {
	beforeEach(() => {
		document.body.replaceChildren()
		setActivePinia(createPinia())
		vi.resetAllMocks()
		vi.mocked(listPlaces).mockResolvedValue({ items: [{ ...aPlace({ id: 'p1', name: 'Hallstatt' }), travel: null }], hiddenNoTravel: 0 })
	})

	it('requires a place or a stop name, and emits the chosen place, date and note', async () => {
		const wrapper = mount(AddStopDialog, { props: { open: true }, global: { stubs: { MapCanvas: true } }, attachTo: document.body })
		await flushPromises()

		expect(buttonNamed('Add stop').disabled).toBe(true)

		await wrapper.findComponent({ name: 'NcSelect' }).vm.$emit('update:modelValue', { id: 'p1', name: 'Hallstatt', label: 'Hallstatt' })
		const dateInput = document.querySelector<HTMLInputElement>('input[type="date"]')!
		dateInput.value = '2026-07-13'
		dateInput.dispatchEvent(new Event('input'))
		const noteInput = document.querySelector<HTMLTextAreaElement>('textarea')!
		noteInput.value = 'Lake walk'
		noteInput.dispatchEvent(new Event('input'))
		await flushPromises()

		expect(buttonNamed('Add stop').disabled).toBe(false)
		buttonNamed('Add stop').click()
		await flushPromises()

		expect(wrapper.emitted('add')).toEqual([[{ placeId: 'p1', name: null, date: '2026-07-13', note: 'Lake walk' }]])
		wrapper.unmount()
	})

	it('prefills the date and takes coordinates and name from a location search', async () => {
		const wrapper = mount(AddStopDialog, {
			props: { open: true, initialDate: '2026-07-14' },
			global: { stubs: { MapCanvas: true } },
			attachTo: document.body,
		})
		await flushPromises()

		wrapper.findComponent(LocationPicker).vm.$emit('choose', { lat: 47.2692, lon: 11.4041, label: 'Innsbruck, Tyrol, Austria' })
		await flushPromises()

		expect(buttonNamed('Add stop').disabled).toBe(false)
		buttonNamed('Add stop').click()
		await flushPromises()

		expect(wrapper.emitted('add')).toEqual([[{
			placeId: null,
			name: 'Innsbruck',
			date: '2026-07-14',
			note: null,
			latitude: 47.2692,
			longitude: 11.4041,
		}]])
		wrapper.unmount()
	})
})
