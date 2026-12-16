/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { dayAnchor, dayHeading, dayKey, dayShortLabel, legText, transferLegText } from '../../../src/utils/stopLabels.ts'

describe('day labels', () => {
	const days = [
		{ date: '2026-08-12', stops: [], loose: [] },
		{ date: '2026-08-14', stops: [], loose: [] },
		{ date: null, stops: [], loose: [] },
	]

	it('builds stable keys and anchors for dated and undated days', () => {
		expect(dayKey('2026-08-12')).toBe('2026-08-12')
		expect(dayKey(null)).toBe('undated')
		expect(dayAnchor('2026-08-12')).toBe('trip-day-2026-08-12')
		expect(dayAnchor(null)).toBe('trip-day-undated')
	})

	it('formats the full heading and the short label from the first dated day', () => {
		expect(days.map((day) => dayHeading('2026-08-12', day))).toEqual(['Day 1 · Wed, Aug 12', 'Day 3 · Fri, Aug 14', 'Undated'])
		expect(days.map((day) => dayShortLabel('2026-08-12', day))).toEqual(['Day 1', 'Day 3', 'Undated'])
	})
})

describe('legText', () => {
	it('tells how long and how far the way was', () => {
		expect(legText({ seconds: 2400, distanceM: 12_300 })).toBe('40 min later · 12 km')
	})

	it('tells only what is known', () => {
		expect(legText({ seconds: null, distanceM: 12_300 })).toBe('12 km')
		expect(legText({ seconds: 5400, distanceM: null })).toBe('1 h 30 min later')
	})

	it('leaves out what is too short to tell', () => {
		expect(legText({ seconds: 59, distanceM: 499 })).toBeNull()
		expect(legText({ seconds: 60, distanceM: 500 })).toBe('1 min later · 1 km')
	})

	it('formats estimated driving and walking legs with their mode', () => {
		expect(legText({ seconds: 5400, distanceM: 120_000, estimated: true, mode: 'road' })).toBe('~1 h 30 min drive · 120 km')
		expect(legText({ seconds: 600, distanceM: 750, estimated: true, mode: 'foot' })).toBe('~10 min walk · 1 km')
	})

	it('prefixes straight-line fallback leg distances with ≈', () => {
		expect(legText({ seconds: 2400, distanceM: 12_300, distanceEstimated: true })).toBe('40 min later · ≈ 12 km')
	})

	it('tells nothing when nothing is known', () => {
		expect(legText({ seconds: null, distanceM: null })).toBeNull()
	})
})

describe('transferLegText', () => {
	it('formats inter-day arrival transfers with routed or estimated distance', () => {
		expect(transferLegText({ seconds: 50_000, distanceM: 210_000 })).toBe('Transfer · 210 km')
		expect(transferLegText({ seconds: 50_000, distanceM: 210_000, distanceEstimated: true })).toBe('Transfer · ≈ 210 km')
		expect(transferLegText({ seconds: 50_000, distanceM: 300 })).toBeNull()
	})
})
