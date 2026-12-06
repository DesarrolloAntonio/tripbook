/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { StopLeg, TripStop } from '../models/tripStops.ts'

import { t } from '../l10n.ts'
import { formatDistance, formatDuration } from './formatTravel.ts'

const SHORTEST_TOLD = { seconds: 60, meters: 500 }

/** The name of the stop, or "Stop 3" while it has none. */
export function stopTitle(stop: TripStop): string {
	return stop.stop.name ?? t('tripbook', 'Stop {number}', { number: stop.number })
}

/** The id of the element that shows the stop in the list, to scroll to it. */
export function stopAnchor(stopId: string): string {
	return `trip-stop-${stopId}`
}

/** "40 min · 12 km" for the way between two stops; only the parts that are known and worth telling, null when none is. */
export function legText(leg: StopLeg): string | null {
	const parts = [
		leg.seconds !== null && leg.seconds >= SHORTEST_TOLD.seconds ? formatDuration(leg.seconds) : null,
		leg.distanceM !== null && leg.distanceM >= SHORTEST_TOLD.meters ? formatDistance(leg.distanceM) : null,
	].filter((part) => part !== null)
	return parts.length === 0 ? null : parts.join(' · ')
}
