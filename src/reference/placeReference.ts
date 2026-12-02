/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { CategoryFields, CategoryKey } from '../api/types.ts'

/** The type of the rich object PlaceReferences.php sends; the widget is registered under it. */
export const PLACE_REFERENCE_TYPE = 'tripbook_place'

/** The rich object of a place link, as PlaceReferences.php builds it. */
export interface PlaceReference {
	name: string
	locationText: string | null
	category: CategoryKey
	/**
	 * The user's category the place is in; null for a built-in one (the widget is drawn in other
	 * apps, without the categories at hand). Absent from previews cached before custom categories.
	 */
	customCategory?: CategoryFields | null
	rating: number | null
	coverUrl: string | null
	/** Already worded by the server ("1 h 20 min"); null without a known drive time. */
	driveTime: string | null
	url: string
}
