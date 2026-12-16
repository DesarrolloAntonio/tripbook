/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Stop, TripPhoto } from '../../../src/api/types.ts'

import { mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import TripDays from '../../../src/components/TripDays.vue'
import TripStop from '../../../src/components/TripStop.vue'
import { daysWithStops, stopsOf } from '../../../src/models/tripStops.ts'
import { routes } from '../../../src/router.ts'
import { aPlace, aStop, aTripPhoto } from '../fixtures.ts'

function mountDays(stops: Stop[], photos: TripPhoto[]) {
	return mount(TripDays, { props: { days: daysWithStops(stopsOf(stops, photos), photos), places: null } })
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

	it('tells between stops of a day and shows inter-day arrival transfers on the arriving day', () => {
		const wrapper = mountDays([aStop({ id: 's1' }), aStop({ id: 's2' }), aStop({ id: 's3' })], [
			aTripPhoto({ id: 'a', stopId: 's1', takenAt: '2026-08-12T10:00:00', latitude: 64.31, longitude: -20.3 }),
			aTripPhoto({ id: 'b', stopId: 's1', takenAt: '2026-08-12T10:20:00', latitude: 64.31, longitude: -20.3 }),
			aTripPhoto({ id: 'c', stopId: 's2', takenAt: '2026-08-12T11:00:00', latitude: 64.33, longitude: -20.12 }),
			aTripPhoto({ id: 'd', stopId: 's3', takenAt: '2026-08-13T09:00:00', latitude: 64.15, longitude: -21.94 }),
		])

		expect(wrapper.findAll('.trip-leg').map((leg) => leg.text())).toEqual(['40 min later · ≈ 9 km', 'Transfer · ≈ 90 km'])
	})

	it('gives each stop the place it was at or probably was at, and passes on what the user decides', () => {
		const place = aPlace({ id: 'p1' })
		const stops = [aStop({ id: 's1' }), aStop({ id: 's2', placeId: 'p1', match: 'confirmed' })]
		const photos = [aTripPhoto({ id: 'a', stopId: 's1', takenAt: '2026-08-12T10:00:00' }), aTripPhoto({ id: 'b', stopId: 's2', takenAt: '2026-08-13T15:00:00' })]
		const wrapper = mount(TripDays, {
			props: { days: daysWithStops(stopsOf(stops, photos), photos), places: { places: [place], suggestions: [{ stopId: 's1', placeId: 'p1' }] } },
			global: { plugins: [createPinia(), createRouter({ history: createMemoryHistory(), routes })] },
		})
		const [first, second] = wrapper.findAllComponents(TripStop)

		expect([first!.props('place'), second!.props('place')]).toEqual([{ kind: 'suggested', place }, { kind: 'confirmed', place }])
		first!.vm.$emit('decidePlace', { kind: 'reject', stop: stops[0], placeId: 'p1' })
		expect(wrapper.emitted('decidePlace')).toEqual([[{ kind: 'reject', stop: stops[0], placeId: 'p1' }]])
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

	it('keeps the real day number when only a later day is shown', () => {
		const all = daysWithStops([], [
			aTripPhoto({ id: 'a', takenAt: '2026-08-12T10:00:00' }),
			aTripPhoto({ id: 'b', takenAt: '2026-08-14T10:00:00' }),
		])
		const wrapper = mount(TripDays, { props: { days: [all[1]!], firstDate: all[0]!.date, places: null } })

		expect(wrapper.get('h3').text()).toBe('Day 3 · Fri, Aug 14')
	})

	it('folds and unfolds a day from its heading, and unfolds it when asked', async () => {
		const photos = [
			aTripPhoto({ id: 'a', stopId: 's1', takenAt: '2026-08-12T10:00:00' }),
			aTripPhoto({ id: 'b', stopId: 's1', takenAt: '2026-08-12T11:00:00' }),
			aTripPhoto({ id: 'c', takenAt: '2026-08-13T09:00:00' }),
		]
		const wrapper = mount(TripDays, {
			props: { days: daysWithStops(stopsOf([aStop({ id: 's1', name: 'Geysir' })], photos), photos), places: null },
		})
		const firstDay = wrapper.findAll('.trip-days__day')[0]!

		const toggle = firstDay.get('.trip-days__toggle')
		expect(toggle.attributes('aria-expanded')).toBe('true')
		await toggle.trigger('click')

		expect(toggle.attributes('aria-expanded')).toBe('false')
		expect(firstDay.find('.trip-days__timeline').exists()).toBe(false)
		expect(firstDay.get('.trip-days__summary').text()).toBe('2 photos')

		wrapper.vm.unfold('2026-08-12')
		await wrapper.vm.$nextTick()

		expect(toggle.attributes('aria-expanded')).toBe('true')
		expect(firstDay.find('.trip-days__timeline').exists()).toBe(true)
	})

	it('unfolds a folded day when asked to reveal one of its stops', async () => {
		const scrollIntoView = vi.fn()
		const photos = [aTripPhoto({ id: 'a', stopId: 's1', takenAt: '2026-08-12T10:00:00' })]
		const wrapper = mount(TripDays, {
			props: { days: daysWithStops(stopsOf([aStop({ id: 's1', name: 'Geysir' })], photos), photos), places: null },
			attachTo: document.body,
		})

		await wrapper.get('.trip-days__toggle').trigger('click')
		expect(wrapper.find('.trip-stop').exists()).toBe(false)

		Element.prototype.scrollIntoView = scrollIntoView
		await wrapper.vm.revealStop('s1')

		expect(wrapper.find('.trip-stop').exists()).toBe(true)
		expect(scrollIntoView).toHaveBeenCalledWith({ behavior: 'smooth', block: 'start' })
		wrapper.unmount()
	})

	it('temporarily expands folded days while printAll is true', async () => {
		const photos = [aTripPhoto({ id: 'a', stopId: 's1', takenAt: '2026-08-12T10:00:00' })]
		const wrapper = mount(TripDays, {
			props: { days: daysWithStops(stopsOf([aStop({ id: 's1', name: 'Geysir' })], photos), photos), places: null, printAll: false },
		})

		await wrapper.get('.trip-days__toggle').trigger('click')
		expect(wrapper.find('.trip-stop').exists()).toBe(false)

		await wrapper.setProps({ printAll: true })
		expect(wrapper.find('.trip-stop').exists()).toBe(true)

		await wrapper.setProps({ printAll: false })
		expect(wrapper.find('.trip-stop').exists()).toBe(false)
	})
})
