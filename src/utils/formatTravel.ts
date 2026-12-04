/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PlaceTravel } from '../api/types.ts'

import { n, t } from '@nextcloud/l10n'

const SECONDS_PER_MINUTE = 60
const MINUTES_PER_HOUR = 60
const METERS_PER_KILOMETER = 1000

/** "1 h 40 min", "2 h" or "40 min"; rounded to the minute. */
export function formatDuration(seconds: number): string {
	const totalMinutes = Math.round(seconds / SECONDS_PER_MINUTE)
	const hours = Math.floor(totalMinutes / MINUTES_PER_HOUR)
	const minutes = totalMinutes % MINUTES_PER_HOUR

	const parts: string[] = []
	if (hours > 0) {
		parts.push(n('tripbook', '%n h', '%n h', hours))
	}
	if (minutes > 0 || hours === 0) {
		parts.push(n('tripbook', '%n min', '%n min', minutes))
	}
	return parts.join(' ')
}

/** "132 km"; rounded to the kilometre. */
export function formatDistance(meters: number): string {
	return n('tripbook', '%n km', '%n km', Math.round(meters / METERS_PER_KILOMETER))
}

/**
 * What to tell about the drive to a place: "1 h 40 min · 132 km", or why there is no figure.
 * `null` when there is nothing worth saying (a place without coordinates).
 */
export function travelText(travel: PlaceTravel | null, homeSet: boolean): string | null {
	if (!homeSet) {
		return t('tripbook', 'Set your home to see drive times')
	}
	switch (travel?.status) {
		case 'ok':
			return knownTravelText(travel)
		case 'pending':
			return t('tripbook', 'Computing drive time…')
		case 'failed':
			return t('tripbook', 'Drive time not available')
		case 'no_route':
			return t('tripbook', 'No route by road')
		default:
			return null
	}
}

function knownTravelText({ durationS, distanceM }: PlaceTravel): string | null {
	if (durationS === null || distanceM === null) {
		return null
	}
	return `${formatDuration(durationS)} · ${formatDistance(distanceM)}`
}
