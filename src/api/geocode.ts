/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { GeocodeResult } from './types.ts'

import { ocsData } from './http.ts'

/** Up to 5 matches for a name or address, best first. */
export function geocode(query: string): Promise<GeocodeResult[]> {
	return ocsData('GET', '/geocode', { params: { q: query } })
}
