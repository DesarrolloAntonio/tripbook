/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PageConfig } from '../../../src/api/types.ts'

import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import PlaceFacts from '../../../src/components/PlaceFacts.vue'
import { aPlace } from '../fixtures.ts'

vi.mock('@nextcloud/initial-state', () => ({
	loadState: () => ({ homeSet: true } satisfies Partial<PageConfig>),
}))

const DRIVE = { status: 'ok', durationS: 5400, distanceM: 120_000 } as const

function mountFacts(place = aPlace(), travel: typeof DRIVE | null = DRIVE) {
	return mount(PlaceFacts, { props: { place, travel } })
}

describe('PlaceFacts', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
	})

	it('shows where the place is and how long the drive takes', () => {
		const wrapper = mountFacts(aPlace({ locationText: 'Paris, France' }))

		expect(wrapper.text()).toContain('Paris, France')
		expect(wrapper.text()).toContain('1 h 30 min · 120 km')
	})

	it('leaves out the location and the drive of a place that has neither', () => {
		const wrapper = mountFacts(aPlace({ locationText: null, latitude: null, longitude: null }), null)

		expect(wrapper.text()).not.toContain('km')
		expect(wrapper.find('.place-facts__location').exists()).toBe(false)
	})

	it('emits the rating that was clicked', async () => {
		const wrapper = mountFacts()

		await wrapper.find('button[aria-label="4 stars"]').trigger('click')

		expect(wrapper.emitted('update:rating')).toEqual([[4]])
	})

	it('emits the status the switch was turned to', async () => {
		const wrapper = mountFacts(aPlace({ status: 'planned' }))

		await wrapper.find('input[type="checkbox"]').setValue(true)

		expect(wrapper.emitted('update:status')).toEqual([['visited']])
	})
})
