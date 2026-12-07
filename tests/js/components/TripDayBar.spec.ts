/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import TripDayBar from '../../../src/components/TripDayBar.vue'
import { daysWithStops } from '../../../src/models/tripStops.ts'
import { aTripPhoto } from '../fixtures.ts'

describe('TripDayBar', () => {
	it('lists every day by its short label with the full heading on hover, and selects it on click', async () => {
		const days = daysWithStops([], [
			aTripPhoto({ id: 'a', takenAt: '2026-08-12T10:00:00' }),
			aTripPhoto({ id: 'b', takenAt: '2026-08-14T09:00:00' }),
			aTripPhoto({ id: 'u', takenAt: null }),
		])
		const wrapper = mount(TripDayBar, { props: { days } })

		const buttons = wrapper.findAll('button')
		expect(buttons.map((button) => button.text())).toEqual(['Day 1', 'Day 3', 'Undated'])
		expect(buttons.map((button) => button.attributes('title'))).toEqual(['Day 1 · Wed, Aug 12', 'Day 3 · Fri, Aug 14', 'Undated'])

		await buttons[1]!.trigger('click')
		await buttons[2]!.trigger('click')

		expect(wrapper.emitted('select')).toEqual([['2026-08-14'], [null]])
	})
})
