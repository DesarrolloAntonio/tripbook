/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { TagCount } from '../api/types.ts'

/** Tags are one tag whatever their case, as on the server. */
export function sameTag(a: string, b: string): boolean {
	return a.toLowerCase() === b.toLowerCase()
}

/**
 * "Pueblo-bonito", "pueblo bonito" and "Pueblobonito" are written alike: only case, accents,
 * spaces, hyphens and underscores are let go. Any other sign tells tags apart, or two emoji
 * would be one tag, and so would "c++" and "c#".
 */
function spellingKey(tag: string): string {
	return tag
		.normalize('NFD')
		.replace(/\p{M}/gu, '')
		.toLowerCase()
		.replace(/[\s\p{Pd}\p{Pc}]/gu, '')
}

/** Tags written alike: `others` would merge into `main`, the most used of them. */
export interface SimilarTags {
	main: TagCount
	others: TagCount[]
}

/**
 * Tags written alike but stored apart, which are probably meant to be one. `tags` comes most
 * used first, so each group's first tag is its main one, and the groups keep that order.
 */
export function similarTags(tags: readonly TagCount[]): SimilarTags[] {
	const groups = new Map<string, SimilarTags>()
	for (const tag of tags) {
		const key = spellingKey(tag.tag)
		const group = groups.get(key)
		if (group === undefined) {
			groups.set(key, { main: tag, others: [] })
		} else {
			group.others.push(tag)
		}
	}
	return [...groups.values()].filter((group) => group.others.length > 0)
}
