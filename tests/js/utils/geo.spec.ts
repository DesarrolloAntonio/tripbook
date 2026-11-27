/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { distanceInMeters } from '../../../src/utils/geo.ts'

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
