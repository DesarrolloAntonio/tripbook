/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { formatDay, formatTimeRange, formatTripRange } from '../../../src/utils/formatTripDates.ts'

/** Intl spaces some ranges with thin spaces. */
function plain(text: string): string {
	return text.replace(/\s/g, ' ')
}

describe('formatTripRange', () => {
	it('writes the range the way the locale does', () => {
		expect(plain(formatTripRange({ start: '2026-08-12', end: '2026-08-19' }, 'en-US'))).toBe('Aug 12 – 19, 2026')
		expect(formatTripRange({ start: '2026-08-12', end: '2026-08-19' }, 'es-ES')).toBe('12–19 ago 2026')
	})

	it('writes a single day, or one known side, as a date', () => {
		expect(formatTripRange({ start: '2026-08-12', end: '2026-08-12' }, 'en-US')).toBe('Aug 12, 2026')
		expect(formatTripRange({ start: null, end: '2026-08-19' }, 'en-US')).toBe('Aug 19, 2026')
	})

	it('writes nothing without dates', () => {
		expect(formatTripRange({ start: null, end: null }, 'en-US')).toBe('')
	})
})

describe('formatDay', () => {
	it('writes the weekday and the date of a day', () => {
		expect(formatDay('2026-08-12', 'en-US')).toBe('Wed, Aug 12')
	})
})

describe('formatTimeRange', () => {
	it('shows the camera times as they were written, whatever the zone of the browser', () => {
		expect(plain(formatTimeRange('2026-08-12T10:05:00', '2026-08-12T13:30:00', 'en-US'))).toBe('10:05 AM – 1:30 PM')
		expect(plain(formatTimeRange('2026-08-12T10:05:00', '2026-08-12T13:30:00', 'es-ES'))).toBe('10:05–13:30')
	})

	it('is one time when both fall in the same minute', () => {
		expect(plain(formatTimeRange('2026-08-12T10:05:00', '2026-08-12T10:05:40', 'en-US'))).toBe('10:05 AM')
	})
})
