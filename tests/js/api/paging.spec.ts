/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { fetchAllPages, fetchRange, fetchUpTo, MAX_PAGE_SIZE } from '../../../src/api/paging.ts'

/** A source of `total` numbers, served in pages. */
function source(total: number) {
	return async (limit: number, offset: number) => Array.from({ length: Math.max(0, Math.min(limit, total - offset)) }, (_, index) => offset + index)
}

describe('paging', () => {
	it('fetchAllPages reads until a short page', async () => {
		expect(await fetchAllPages(source(MAX_PAGE_SIZE + 3))).toHaveLength(MAX_PAGE_SIZE + 3)
	})

	it('fetchUpTo stops at the limit and says more exist', async () => {
		const result = await fetchUpTo(source(MAX_PAGE_SIZE * 3), MAX_PAGE_SIZE)

		expect(result.items).toHaveLength(MAX_PAGE_SIZE)
		expect(result.truncated).toBe(true)
	})

	it('fetchUpTo is not truncated when the source has exactly the limit', async () => {
		const result = await fetchUpTo(source(MAX_PAGE_SIZE), MAX_PAGE_SIZE)

		expect(result.items).toHaveLength(MAX_PAGE_SIZE)
		expect(result.truncated).toBe(false)
	})

	it('fetchRange reads the items asked for from an offset on, in as many pages as they take', async () => {
		const range = await fetchRange(source(MAX_PAGE_SIZE * 3), 7, MAX_PAGE_SIZE + 2)

		expect(range).toHaveLength(MAX_PAGE_SIZE + 2)
		expect([range[0], range.at(-1)]).toEqual([7, MAX_PAGE_SIZE + 8])
	})

	it('fetchRange ends where the source does', async () => {
		expect(await fetchRange(source(10), 7, 20)).toEqual([7, 8, 9])
	})
})
