/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PublicTrip } from '../../../src/api/types.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import PublicTripView from '../../../src/views/PublicTripView.vue'
import * as tripsApi from '../../../src/api/trips.ts'

vi.mock('../../../src/utils/loadMapLibre.ts', () => ({ loadMapLibre: vi.fn() }))

function aPublicTrip(overrides: Partial<PublicTrip> = {}): PublicTrip {
	return {
		token: 'deadbeef0123456789abcdef01234567',
		name: 'Alps Road Trip',
		startDate: '2026-08-12',
		endDate: '2026-08-13',
		notes: 'Mountain adventure',
		dayNotes: { '2026-08-12': 'Sunny pass' },
		coverPhotoId: 'p1',
		showMap: true,
		showFigures: true,
		showDays: true,
		showNotes: true,
		showPhotos: true,
		figures: { days: 2, stops: 1, photos: 1, distanceM: 120_000 },
		stops: [{ id: 's1', name: 'Salzburg', placeName: null, note: 'Old town', date: '2026-08-12', latitude: 47.8095, longitude: 13.055, position: 0 }],
		photos: [{ id: 'p1', takenAt: '2026-08-12T10:00:00', latitude: 47.8095, longitude: 13.055, stopId: 's1' }],
		route: { distanceM: 120_000, segments: [], legs: [] },
		...overrides,
	}
}

describe('PublicTripView', () => {
	it('shows a not-found state when the share link is missing or revoked', () => {
		const wrapper = mount(PublicTripView, { props: { trip: null, mapStyleUrl: '' } })

		expect(wrapper.text()).toContain('Shared trip not found')
	})

	it('renders the shared trip sections using public photo preview URLs and respects toggles', async () => {
		const trip = aPublicTrip()
		const wrapper = mount(PublicTripView, {
			props: { trip, mapStyleUrl: '' },
			global: { stubs: { TripMap: true } },
		})
		await flushPromises()

		expect(wrapper.get('h1').text()).toBe('Alps Road Trip')
		expect(wrapper.get('.public-trip__cover').attributes('src')).toContain(`/s/${trip.token}/photos/p1/preview`)
		expect(wrapper.text()).toContain('Mountain adventure')
		expect(wrapper.text()).toContain('Sunny pass')
		expect(wrapper.text()).toContain('Old town')
		expect(wrapper.text()).toContain('120 km')
		expect(wrapper.findAll('.trip-photo-tile')).toHaveLength(1)
		expect(wrapper.find('.trip-header__change-cover').exists()).toBe(false)
		expect(wrapper.text()).not.toContain('Change cover')
		expect(wrapper.get('.public-trip__footer').element.tagName).toBe('DIV')
		expect(document.title).toBe('Alps Road Trip')

		const restricted = mount(PublicTripView, {
			props: {
				trip: aPublicTrip({ showMap: false, showFigures: false, showDays: false, showNotes: false, showPhotos: false, figures: null, notes: null, dayNotes: null, coverPhotoId: null, stops: [], photos: [], route: null }),
				mapStyleUrl: '',
			},
			global: { stubs: { TripMap: true } },
		})
		expect(restricted.find('.public-trip__cover').exists()).toBe(false)
		expect(restricted.find('.trip-figures').exists()).toBe(false)
		expect(restricted.find('.public-trip__days').exists()).toBe(false)
		expect(restricted.text()).not.toContain('Mountain adventure')
	})

	it('unfolds collapsed days while printing when Print is clicked', async () => {
		const wrapper = mount(PublicTripView, {
			props: { trip: aPublicTrip(), mapStyleUrl: '' },
			global: { stubs: { TripMap: true } },
		})
		await flushPromises()

		await wrapper.get('.public-trip__day-toggle').trigger('click')
		expect(wrapper.find('.public-trip__stop').exists()).toBe(false)

		let stopVisibleDuringPrint = false
		const printSpy = vi.spyOn(window, 'print').mockImplementation(() => {
			stopVisibleDuringPrint = wrapper.find('.public-trip__stop').exists()
		})

		const printButton = wrapper.findAll('button').find((button) => button.text().includes('Print'))
		expect(printButton).toBeDefined()
		await printButton!.trigger('click')
		await flushPromises()

		expect(printSpy).toHaveBeenCalledTimes(1)
		expect(stopVisibleDuringPrint).toBe(true)
		expect(wrapper.find('.public-trip__stop').exists()).toBe(false)
		printSpy.mockRestore()
	})

	it('loads the full public route asynchronously when the page did not include a cached route', async () => {
		const routeSpy = vi.spyOn(tripsApi, 'getPublicTripRoute').mockResolvedValue({
			distanceM: 185_000,
			segments: [{ kind: 'road', coordinates: [[13.055, 47.8095], [11.3928, 47.2692]] }],
			legs: [{ fromStopId: 's1', toStopId: 's2', kind: 'road', distanceM: 185_000, durationS: 7200 }],
		})

		const wrapper = mount(PublicTripView, {
			props: {
				trip: aPublicTrip({
					route: null,
					figures: { days: 2, stops: 2, photos: 2, distanceM: null },
					stops: [
						{ id: 's1', name: 'Salzburg', placeName: null, note: null, date: '2026-08-12', latitude: 47.8095, longitude: 13.055, position: 0 },
						{ id: 's2', name: 'Innsbruck', placeName: null, note: null, date: '2026-08-13', latitude: 47.2692, longitude: 11.3928, position: 0 },
					],
					photos: [
						{ id: 'p1', takenAt: '2026-08-12T10:00:00', latitude: 47.8095, longitude: 13.055, stopId: 's1' },
						{ id: 'p2', takenAt: '2026-08-13T10:00:00', latitude: 47.2692, longitude: 11.3928, stopId: 's2' },
					],
				}),
				mapStyleUrl: '',
			},
			global: { stubs: { TripMap: true } },
		})
		await flushPromises()

		expect(routeSpy).toHaveBeenCalledWith('deadbeef0123456789abcdef01234567')
		expect(wrapper.text()).toContain('185 km')
		routeSpy.mockRestore()
	})
})
