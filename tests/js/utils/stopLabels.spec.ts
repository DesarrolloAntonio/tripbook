/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { legText } from '../../../src/utils/stopLabels.ts'

describe('legText', () => {
	it('tells how long and how far the way was', () => {
		expect(legText({ seconds: 2400, distanceM: 12_300 })).toBe('40 min · 12 km')
	})

	it('tells only what is known', () => {
		expect(legText({ seconds: null, distanceM: 12_300 })).toBe('12 km')
		expect(legText({ seconds: 5400, distanceM: null })).toBe('1 h 30 min')
	})

	it('leaves out what is too short to tell', () => {
		expect(legText({ seconds: 59, distanceM: 499 })).toBeNull()
		expect(legText({ seconds: 60, distanceM: 500 })).toBe('1 min · 1 km')
	})

	it('tells nothing when nothing is known', () => {
		expect(legText({ seconds: null, distanceM: null })).toBeNull()
	})
})
