/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import TripDays from '../../../src/components/TripDays.vue'
import { aTripPhoto } from '../fixtures.ts'

describe('TripDays', () => {
	it('shows the days in order, numbered from the first one, with the undated photos last', () => {
		const wrapper = mount(TripDays, {
			props: {
				photos: [
					aTripPhoto({ id: 'u', takenAt: null }),
					aTripPhoto({ id: 'c', takenAt: '2026-08-14T09:00:00' }),
					aTripPhoto({ id: 'a', takenAt: '2026-08-12T10:00:00' }),
					aTripPhoto({ id: 'b', takenAt: '2026-08-12T18:00:00' }),
				],
			},
		})

		expect(wrapper.findAll('h3').map((heading) => heading.text())).toEqual(['Day 1 · Wed, Aug 12', 'Day 3 · Fri, Aug 14', 'Undated'])
		expect(wrapper.findAll('section').map((day) => day.findAll('img').map((image) => image.attributes('src')?.match(/trip-photos\/(\w+)/)?.[1]))).toEqual([['a', 'b'], ['c'], ['u']])
	})

	it('passes on the photo to open', async () => {
		const wrapper = mount(TripDays, { props: { photos: [aTripPhoto({ id: 'a' })] } })

		await wrapper.get('button').trigger('click')

		expect(wrapper.emitted('open')).toEqual([['a']])
	})
})
