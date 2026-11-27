/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { distanceInMeters, formatLatLon, parseLatLon } from '../../../src/utils/geo.ts'

describe('distanceInMeters', () => {
	it('is zero for the same point', () => {
		expect(distanceInMeters({ lat: 48.8584, lon: 2.2945 }, { lat: 48.8584, lon: 2.2945 })).toBe(0)
	})

	it('measures along the great circle', () => {
		// Eiffel Tower to the Louvre pyramid: about 3.2 km.
		const meters = distanceInMeters({ lat: 48.8584, lon: 2.2945 }, { lat: 48.8611, lon: 2.3358 })

		expect(meters).toBeGreaterThan(3000)
		expect(meters).toBeLessThan(3200)
	})

	it('measures a degree of latitude as about 111 km', () => {
		expect(distanceInMeters({ lat: 0, lon: 0 }, { lat: 1, lon: 0 })).toBeCloseTo(111_195, -1)
	})
})

describe('parseLatLon', () => {
	it.each([
		['48.8584, 2.2945', { lat: 48.8584, lon: 2.2945 }],
		['-33.8568 151.2153', { lat: -33.8568, lon: 151.2153 }],
		[' 40;-3 ', { lat: 40, lon: -3 }],
	])('reads %s', (text, point) => {
		expect(parseLatLon(text)).toEqual(point)
	})

	it('reads what formatLatLon writes', () => {
		expect(parseLatLon(formatLatLon({ lat: 48.858_412, lon: -2.294_5 }))).toEqual({ lat: 48.85841, lon: -2.2945 })
	})

	it.each(['', 'Paris', '48.8584', '91, 0', '0, 181', '48.8584, 2.2945, 7'])('rejects %s', (text) => {
		expect(parseLatLon(text)).toBeNull()
	})
})
