/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** The largest `limit` the list endpoints accept. */
export const MAX_PAGE_SIZE = 500

export interface LimitedItems<T> {
	items: T[]
	/** More items exist than `maxItems`. */
	truncated: boolean
}

/** Fetches pages of `MAX_PAGE_SIZE` until one comes back short, or `maxItems` are exceeded. */
export async function fetchUpTo<T>(fetchPage: (limit: number, offset: number) => Promise<T[]>, maxItems: number): Promise<LimitedItems<T>> {
	const all: T[] = []
	let page: T[]
	do {
		page = await fetchPage(MAX_PAGE_SIZE, all.length)
		all.push(...page)
	} while (page.length === MAX_PAGE_SIZE && all.length <= maxItems)
	return { items: all.slice(0, maxItems), truncated: all.length > maxItems }
}

export async function fetchAllPages<T>(fetchPage: (limit: number, offset: number) => Promise<T[]>): Promise<T[]> {
	return (await fetchUpTo(fetchPage, Number.POSITIVE_INFINITY)).items
}
