/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Stats } from './types.ts'

import { ocsData } from './http.ts'

/** Unfiltered counts of the user's places, for the navigation. */
export function getStats(): Promise<Stats> {
	return ocsData('GET', '/stats')
}
