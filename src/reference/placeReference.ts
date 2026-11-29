/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Category, PlaceStatus } from '../api/types.ts'

/** The type of the rich object PlaceReferences.php sends; the widget is registered under it. */
export const PLACE_REFERENCE_TYPE = 'tripbook_place'

/** The rich object of a place link, as PlaceReferences.php builds it. */
export interface PlaceReference {
	id: string
	name: string
	locationText: string | null
	category: Category
	/** The category in the user's language, for clients that show text only. */
	categoryLabel: string
	status: PlaceStatus
	rating: number | null
	coverUrl: string | null
	/** Already worded by the server ("1 h 20 min"); null without a known drive time. */
	driveTime: string | null
	url: string
}
