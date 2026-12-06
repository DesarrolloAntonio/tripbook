/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TripStop } from '../models/tripStops.ts'

import { t } from '@nextcloud/l10n'

/** The name of the stop, or "Stop 3" while it has none. */
export function stopTitle(stop: TripStop): string {
	return stop.stop.name ?? t('tripbook', 'Stop {number}', { number: stop.number })
}

/** The id of the element that shows the stop in the list, to scroll to it. */
export function stopAnchor(stopId: string): string {
	return `trip-stop-${stopId}`
}
