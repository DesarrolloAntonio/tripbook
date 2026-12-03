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

/** Renames the tag on every place; to an existing tag, merges them. Resolves to the number of places changed. */
export async function renameTag(tag: string, name: string): Promise<number> {
	return (await ocsData<{ places: number }>('POST', '/tags/rename', { body: { tag, name } })).places
}

/** Removes the tag from every place. Resolves to the number of places changed. */
export async function removeTag(tag: string): Promise<number> {
	return (await ocsData<{ places: number }>('POST', '/tags/remove', { body: { tag } })).places
}
