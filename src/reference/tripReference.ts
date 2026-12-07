/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** The type of the rich object TripReferences.php sends; the widget is registered under it. */
export const TRIP_REFERENCE_TYPE = 'tripbook_trip'

/** The rich object of a trip link, as TripReferences.php builds it. */
export interface TripReference {
	name: string
	dateRange: string | null
	stopCount: number
	photoCount: number
	planned: boolean
	coverUrl: string | null
	url: string
}
