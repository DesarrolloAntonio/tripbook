/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import TripsNavigationSection from '../../../src/components/TripsNavigationSection.vue'
import { listTrips } from '../../../src/api/trips.ts'
import { routes } from '../../../src/router.ts'
import { aTripSummary } from '../fixtures.ts'

vi.mock('@nextcloud/initial-state', () => ({ loadState: () => ({ photosEnabled: false }) }))
vi.mock('../../../src/api/trips.ts')

async function mountSection() {
	const router = createRouter({ history: createMemoryHistory(), routes })
	await router.push('/')
	const wrapper = mount(TripsNavigationSection, { global: { plugins: [router] } })
	await flushPromises()
	return wrapper
}

describe('TripsNavigationSection', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
	})

	it('lists the trips, each linking to its page', async () => {
		vi.mocked(listTrips).mockResolvedValue([aTripSummary({ id: 'trip-1', name: 'Iceland' }), aTripSummary({ id: 'trip-2', name: 'Alps' })])

		const wrapper = await mountSection()

		const links = wrapper.findAll('a').filter((link) => link.attributes('href')?.startsWith('/trip/'))
		expect(links.map((link) => [link.text(), link.attributes('href')])).toEqual([['Iceland', '/trip/trip-1'], ['Alps', '/trip/trip-2']])
	})

	it('explains how to start when there are no trips', async () => {
		vi.mocked(listTrips).mockResolvedValue([])

		const wrapper = await mountSection()

		expect(wrapper.text()).toContain('Create a trip from an album or a folder of photos')
		expect(wrapper.text()).toContain('New trip')
	})
})
