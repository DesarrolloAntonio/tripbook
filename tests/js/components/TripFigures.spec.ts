/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import TripFigures from '../../../src/components/TripFigures.vue'

function shown(figures: InstanceType<typeof TripFigures>['$props']['figures']): string[] {
	return mount(TripFigures, { props: { figures } }).findAll('li').map((figure) => figure.text())
}

describe('TripFigures', () => {
	it('tells the days, the distance, the stops and the photos', () => {
		expect(shown({ days: 8, distanceM: 1_234_400, stops: 23, photos: 412 })).toEqual(['8 days', '1234 km', '23 stops', '412 photos'])
		expect(shown({ days: 1, distanceM: 1400, stops: 1, photos: 1 })).toEqual(['1 day', '1 km', '1 stop', '1 photo'])
	})

	it('leaves out what there is nothing to tell of', () => {
		expect(shown({ days: 0, distanceM: null, stops: 0, photos: 3 })).toEqual(['3 photos'])
		expect(mount(TripFigures, { props: { figures: { days: 0, distanceM: null, stops: 0, photos: 0 } } }).find('ul').exists()).toBe(false)
	})
})
