/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { StopDay, StopLeg, TripStop } from '../models/tripStops.ts'

import { t } from '../l10n.ts'
import { formatDistance, formatDuration } from './formatTravel.ts'
import { dayNumber, formatDay } from './formatTripDates.ts'

const SHORTEST_TOLD = { seconds: 60, meters: 500 }

/** The name of the stop, or "Stop 3" while it has none. */
export function stopTitle(stop: TripStop): string {
	return stop.stop.name ?? t('tripbook', 'Stop {number}', { number: stop.number })
}

/** The id of the element that shows the stop in the list, to scroll to it. */
export function stopAnchor(stopId: string): string {
	return `trip-stop-${stopId}`
}

export const ALL_DAYS = 'all'

/** Stable key for a day (null for undated). */
export function dayKey(date: string | null): string {
	return date ?? 'undated'
}

/** The id of the element that shows the day in the list, to scroll to it. */
export function dayAnchor(date: string | null): string {
	return `trip-day-${dayKey(date)}`
}

/** "Day 1 · Wed, Aug 12", or "Undated" when the photos of the day carry no date. */
export function dayHeading(firstDate: string | null, day: StopDay): string {
	if (day.date === null || firstDate === null) {
		return t('tripbook', 'Undated')
	}
	return t('tripbook', 'Day {number} · {date}', { number: dayNumber(firstDate, day.date), date: formatDay(day.date) })
}

/** "Day 1", or "Undated" for the day selector. */
export function dayShortLabel(firstDate: string | null, day: StopDay): string {
	if (day.date === null || firstDate === null) {
		return t('tripbook', 'Undated')
	}
	return t('tripbook', 'Day {number}', { number: dayNumber(firstDate, day.date) })
}

/** "40 min later · 12 km" (or "~40 min drive · 12 km" / "~10 min walk · 1 km" for planned stops); null when neither is known. */
export function legText(leg: StopLeg): string | null {
	let duration: string | null = null
	if (leg.seconds !== null && leg.seconds >= SHORTEST_TOLD.seconds) {
		if (!leg.estimated) {
			duration = t('tripbook', '{duration} later', { duration: formatDuration(leg.seconds) })
		} else if (leg.mode === 'foot') {
			duration = t('tripbook', '~{duration} walk', { duration: formatDuration(leg.seconds) })
		} else {
			duration = t('tripbook', '~{duration} drive', { duration: formatDuration(leg.seconds) })
		}
	}
	const distance = leg.distanceM !== null && leg.distanceM >= SHORTEST_TOLD.meters
		? (leg.distanceEstimated ? `≈ ${formatDistance(leg.distanceM)}` : formatDistance(leg.distanceM))
		: null
	const parts = [duration, distance].filter((part) => part !== null)
	return parts.length === 0 ? null : parts.join(' · ')
}

/** "Transfer · 120 km" (or "Transfer · ≈ 120 km" while unrouted) for inter-day arrival legs; null when too short. */
export function transferLegText(leg: StopLeg): string | null {
	if (leg.distanceM === null || leg.distanceM < SHORTEST_TOLD.meters) {
		return null
	}
	const distance = leg.distanceEstimated ? `≈ ${formatDistance(leg.distanceM)}` : formatDistance(leg.distanceM)
	return t('tripbook', 'Transfer · {distance}', { distance })
}
