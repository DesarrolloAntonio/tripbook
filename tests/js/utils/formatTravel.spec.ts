/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { formatDistance, formatDuration, travelText } from '../../../src/utils/formatTravel.ts'

describe('formatDuration', () => {
	it.each([
		[6000, '1 h 40 min'],
		[7200, '2 h'],
		[2400, '40 min'],
		[20, '0 min'],
		[5970, '1 h 40 min'],
	])('formats %i seconds as %s', (seconds, expected) => {
		expect(formatDuration(seconds)).toBe(expected)
	})
})

describe('formatDistance', () => {
	it('rounds to whole kilometres', () => {
		expect(formatDistance(132400)).toBe('132 km')
	})
})

describe('travelText', () => {
	it('joins the duration and the distance', () => {
		expect(travelText({ durationS: 6000, distanceM: 132400, status: 'ok' }, true)).toBe('1 h 40 min · 132 km')
	})

	it('tells that the drive time is being computed', () => {
		expect(travelText({ durationS: null, distanceM: null, status: 'pending' }, true)).toBe('Computing drive time…')
	})

	it('tells that there is no route', () => {
		expect(travelText({ durationS: null, distanceM: null, status: 'failed' }, true)).toBe('Drive time not available')
		expect(travelText({ durationS: null, distanceM: null, status: 'no_route' }, true)).toBe('No route by road')
	})

	it('asks to set the home when there is none', () => {
		expect(travelText(null, false)).toBe('Set your home to see drive times')
		expect(travelText({ durationS: null, distanceM: null, status: 'none' }, false)).toBe('Set your home to see drive times')
	})

	it('says nothing for a place without coordinates when the home is set', () => {
		expect(travelText({ durationS: null, distanceM: null, status: 'none' }, true)).toBeNull()
	})
})
