/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TagCount } from './types.ts'

import { ocsData } from './http.ts'

/** The tags of the user's places, most used first. */
export function listTags(): Promise<TagCount[]> {
	return ocsData('GET', '/tags')
}
