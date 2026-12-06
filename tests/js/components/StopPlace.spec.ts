/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { StopPlaceLink } from '../../../src/models/stopPlaces.ts'

import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import StopPlace from '../../../src/components/StopPlace.vue'
import { routes } from '../../../src/router.ts'
import { aPlace } from '../fixtures.ts'

const geysir = aPlace({ id: 'geysir', name: 'Geysir' })

function mountPlace(link: StopPlaceLink) {
	const router = createRouter({ history: createMemoryHistory(), routes })
	return mount(StopPlace, { props: { link }, global: { plugins: [router] } })
}

describe('StopPlace', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
	})

	it('asks whether the stop was at the suggested place, and passes on the answer', async () => {
		const wrapper = mountPlace({ kind: 'suggested', place: geysir })
		const [yes, no] = wrapper.findAll('button')

		expect(wrapper.text()).toContain('Is this Geysir?')
		expect([yes!.text(), no!.text()]).toEqual(['Yes, I was here', 'No'])

		await yes!.trigger('click')
		await no!.trigger('click')

		expect(wrapper.emitted()).toMatchObject({ confirm: [[]], reject: [[]] })
	})

	it('links to the place the stop was at, and asks nothing', () => {
		const wrapper = mountPlace({ kind: 'confirmed', place: geysir })

		expect(wrapper.get('a').text()).toBe('Geysir')
		expect(wrapper.get('a').attributes('href')).toBe('/place/geysir')
		expect(wrapper.find('button').exists()).toBe(false)
	})
})
