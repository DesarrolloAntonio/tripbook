/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** The largest `limit` the list endpoints accept. */
export const MAX_PAGE_SIZE = 500

/** Fetches pages of `MAX_PAGE_SIZE` until one comes back short. */
export async function fetchAllPages<T>(fetchPage: (limit: number, offset: number) => Promise<T[]>): Promise<T[]> {
	const all: T[] = []
	let page: T[]
	do {
		page = await fetchPage(MAX_PAGE_SIZE, all.length)
		all.push(...page)
	} while (page.length === MAX_PAGE_SIZE)
	return all
}
