/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import PlaceVisits from '../../../src/components/PlaceVisits.vue'
import { listPlaceVisits } from '../../../src/api/places.ts'
import { routes } from '../../../src/router.ts'

vi.mock('../../../src/api/places.ts')

async function mountVisits(placeId = 'p1') {
	const wrapper = mount(PlaceVisits, { props: { placeId }, global: { plugins: [createRouter({ history: createMemoryHistory(), routes })] } })
	await flushPromises()
	return wrapper
}

describe('PlaceVisits', () => {
	beforeEach(() => {
		vi.resetAllMocks()
	})

	it('tells the trips the place was visited in, each a link to its trip', async () => {
		vi.mocked(listPlaceVisits).mockResolvedValue([
			{ tripId: 't2', tripName: 'Iceland again', stopId: 's9', date: '2027-06-01' },
			{ tripId: 't1', tripName: 'Iceland', stopId: 's1', date: null },
		])

		const wrapper = await mountVisits()

		expect(listPlaceVisits).toHaveBeenCalledWith('p1')
		expect(wrapper.findAll('a').map((link) => [link.text(), link.attributes('href')])).toEqual([
			['Visited on Iceland again, Jun 1, 2027', '/trip/t2'],
			['Visited on Iceland', '/trip/t1'],
		])
	})

	it('shows nothing for a place no trip was at, or when the visits cannot be read', async () => {
		vi.mocked(listPlaceVisits).mockResolvedValue([])
		expect((await mountVisits()).find('ul').exists()).toBe(false)

		vi.mocked(listPlaceVisits).mockRejectedValue(new Error('down'))
		expect((await mountVisits()).find('ul').exists()).toBe(false)
	})

	it('reads the visits of another place when the sidebar moves on to it', async () => {
		vi.mocked(listPlaceVisits).mockResolvedValue([{ tripId: 't1', tripName: 'Iceland', stopId: 's1', date: null }])
		const wrapper = await mountVisits()
		vi.mocked(listPlaceVisits).mockResolvedValue([])

		await wrapper.setProps({ placeId: 'p2' })
		await flushPromises()

		expect(listPlaceVisits).toHaveBeenLastCalledWith('p2')
		expect(wrapper.find('ul').exists()).toBe(false)
	})
})
