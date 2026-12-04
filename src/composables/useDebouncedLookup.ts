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

	async function lookUp(query: string): Promise<void> {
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
	}

	const lookUpLater = useDebouncedFn(lookUp, delayMs)

	/** Looks `query` up once the calls stop; '' empties the results. */
	function request(query: string): void {
		if (ask(query)) {
			lookUpLater(query)
		}
	}

	/** Looks `query` up without waiting; '' empties the results. */
	function requestNow(query: string): void {
		if (ask(query)) {
			void lookUp(query)
		}
	}

	/** Makes `query` the one whose results count; false when there is nothing to look up. */
	function ask(query: string): boolean {
		latestQuery = query
		pending.value = query !== ''
		if (query === '') {
			results.value = []
		}
		return query !== ''
	}

	return { results, pending, request, requestNow }
}
