/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Stop, TripPhoto } from '../../../src/api/types.ts'

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import TripDays from '../../../src/components/TripDays.vue'
import TripStop from '../../../src/components/TripStop.vue'
import { daysWithStops, stopsOf } from '../../../src/models/tripStops.ts'
import { aStop, aTripPhoto } from '../fixtures.ts'

function mountDays(stops: Stop[], photos: TripPhoto[]) {
	return mount(TripDays, { props: { days: daysWithStops(stopsOf(stops, photos), photos) } })
}

function shownPhotos(wrapper: { findAll: ReturnType<typeof mount>['findAll'] }): (string | undefined)[] {
	return wrapper.findAll('img').map((image) => image.attributes('src')?.match(/trip-photos\/(\w+)/)?.[1])
}

describe('TripDays', () => {
	it('shows the days in order, numbered from the first one, with the undated photos last', () => {
		const wrapper = mountDays([], [
			aTripPhoto({ id: 'u', takenAt: null }),
			aTripPhoto({ id: 'c', takenAt: '2026-08-14T09:00:00' }),
			aTripPhoto({ id: 'a', takenAt: '2026-08-12T10:00:00' }),
			aTripPhoto({ id: 'b', takenAt: '2026-08-12T18:00:00' }),
		])

		expect(wrapper.findAll('h3').map((heading) => heading.text())).toEqual(['Day 1 · Wed, Aug 12', 'Day 3 · Fri, Aug 14', 'Undated'])
		expect(wrapper.findAll('.trip-days__day').map(shownPhotos)).toEqual([['a', 'b'], ['c'], ['u']])
	})

	it('shows the stops of a day and then the photos that are in none', () => {
		const wrapper = mountDays([aStop({ id: 's1', name: 'Geysir' }), aStop({ id: 's2' })], [
			aTripPhoto({ id: 'loose', takenAt: '2026-08-12T08:00:00' }),
			aTripPhoto({ id: 'a', stopId: 's1', takenAt: '2026-08-12T10:00:00' }),
			aTripPhoto({ id: 'b', stopId: 's2', takenAt: '2026-08-12T15:00:00' }),
		])

		expect(wrapper.findAll('h4').map((heading) => heading.text())).toEqual(['Geysir', 'Stop 2', 'Other photos'])
		expect(shownPhotos(wrapper)).toEqual(['a', 'b', 'loose'])
	})

	it('tells between the stops of a day how long and how far the way was, not between two days', () => {
		const wrapper = mountDays([aStop({ id: 's1' }), aStop({ id: 's2' }), aStop({ id: 's3' })], [
			aTripPhoto({ id: 'a', stopId: 's1', takenAt: '2026-08-12T10:00:00', latitude: 64.31, longitude: -20.3 }),
			aTripPhoto({ id: 'b', stopId: 's1', takenAt: '2026-08-12T10:20:00', latitude: 64.31, longitude: -20.3 }),
			aTripPhoto({ id: 'c', stopId: 's2', takenAt: '2026-08-12T11:00:00', latitude: 64.33, longitude: -20.12 }),
			aTripPhoto({ id: 'd', stopId: 's3', takenAt: '2026-08-13T09:00:00', latitude: 64.15, longitude: -21.94 }),
		])

		expect(wrapper.findAll('.trip-leg').map((leg) => leg.text())).toEqual(['40 min · 9 km'])
	})

	it('tells each stop its neighbours, also across days', () => {
		const wrapper = mountDays([aStop({ id: 's1' }), aStop({ id: 's2' })], [
			aTripPhoto({ id: 'a', stopId: 's1', takenAt: '2026-08-12T10:00:00' }),
			aTripPhoto({ id: 'b', stopId: 's2', takenAt: '2026-08-13T15:00:00' }),
		])

		const [first, second] = wrapper.findAllComponents(TripStop)

		expect([first!.props('previous'), first!.props('next')?.stop.id]).toEqual([null, 's2'])
		expect([second!.props('previous')?.stop.id, second!.props('next')]).toEqual(['s1', null])
	})

	it('passes on the photo to open and the edits of its stops', async () => {
		const wrapper = mountDays([aStop({ id: 's1' })], [aTripPhoto({ id: 'a', stopId: 's1' })])

		await wrapper.get('.trip-photo-tile').trigger('click')
		wrapper.getComponent(TripStop).vm.$emit('rename', 'Geysir')
		wrapper.getComponent(TripStop).vm.$emit('merge', 's1', 's0')

		expect(wrapper.emitted('open')).toEqual([['a']])
		expect(wrapper.emitted('renameStop')).toEqual([['s1', 'Geysir']])
		expect(wrapper.emitted('mergeStops')).toEqual([['s1', 's0']])
	})
})
