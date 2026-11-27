/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { ref, shallowRef } from 'vue'
import { useDebouncedFn } from './useDebouncedFn.ts'

/**
 * Looks up what is being typed: `lookup` runs `delayMs` after the last `request`, and only the
 * answer for the latest query is kept (older ones may arrive later). An empty query clears the
 * results without a lookup. A failed lookup of the latest query goes to `onError`.
 */
export function useDebouncedLookup<T>(lookup: (query: string) => Promise<T[]>, delayMs: number, onError: (error: unknown) => void) {
	const results = shallowRef<T[]>([])
	const pending = ref(false)
	let latestQuery = ''

	const lookUpLater = useDebouncedFn(async (query: string) => {
		try {
			const found = await lookup(query)
			if (query === latestQuery) {
				results.value = found
			}
		} catch (error) {
			if (query === latestQuery) {
				onError(error)
			}
		} finally {
			if (query === latestQuery) {
				pending.value = false
			}
		}
	}, delayMs)

	function request(query: string): void {
		latestQuery = query
		pending.value = query !== ''
		if (query === '') {
			results.value = []
			return
		}
		lookUpLater(query)
	}

	return { results, pending, request }
}
