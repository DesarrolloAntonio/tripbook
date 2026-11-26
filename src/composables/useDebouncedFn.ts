/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { onBeforeUnmount } from 'vue'

/** `callback`, delayed until `delayMs` passed without another call; a pending call is dropped on unmount. */
export function useDebouncedFn<Args extends unknown[]>(callback: (...args: Args) => void, delayMs: number): (...args: Args) => void {
	let timer: ReturnType<typeof setTimeout> | undefined

	onBeforeUnmount(() => clearTimeout(timer))

	return (...args) => {
		clearTimeout(timer)
		timer = setTimeout(() => callback(...args), delayMs)
	}
}
