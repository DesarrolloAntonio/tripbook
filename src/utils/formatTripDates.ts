/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripRange } from '../models/trip.ts'

import { getCanonicalLocale } from '@nextcloud/l10n'

// Trip dates are calendar dates of the traveller: formatted in UTC so that no time zone shifts them.
function asDate(isoDate: string): Date {
	return new Date(`${isoDate}T00:00:00Z`)
}

/** "Aug 12 – 19, 2026" in the user's locale; one date when only one side is known; empty without dates. */
export function formatTripRange(range: TripRange, locale = getCanonicalLocale()): string {
	const format = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' })
	const start = range.start ?? range.end
	const end = range.end ?? range.start
	if (start === null || end === null) {
		return ''
	}
	return format.formatRange(asDate(start), asDate(end))
}

/** "Wed, Aug 12" in the user's locale. */
export function formatDay(isoDate: string, locale = getCanonicalLocale()): string {
	return new Intl.DateTimeFormat(locale, { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' }).format(asDate(isoDate))
}

/** Days from `first` to `date`, counting `first` as day 1. */
export function dayNumber(first: string, date: string): number {
	const DAY_MS = 86_400_000
	return Math.round((asDate(date).getTime() - asDate(first).getTime()) / DAY_MS) + 1
}

/**
 * "10:05 AM – 11:30 AM" in the user's locale, one time when both fall in the same minute.
 * The times are the camera's local ones (no zone), so they are shown as they were written.
 */
export function formatTimeRange(first: string, last: string, locale = getCanonicalLocale()): string {
	const format = new Intl.DateTimeFormat(locale, { hour: 'numeric', minute: '2-digit', timeZone: 'UTC' })
	return format.formatRange(new Date(`${first}Z`), new Date(`${last}Z`))
}

/** "Aug 12, 2026, 10:05 AM" in the user's locale (camera local wall-clock time). */
export function formatPhotoDateTime(takenAt: string, locale = getCanonicalLocale()): string {
	return new Intl.DateTimeFormat(locale, {
		day: 'numeric',
		month: 'short',
		year: 'numeric',
		hour: 'numeric',
		minute: '2-digit',
		timeZone: 'UTC',
	}).format(new Date(`${takenAt}Z`))
}
