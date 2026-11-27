/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Ref, WatchSource } from 'vue'

import { onBeforeUnmount, watch } from 'vue'

/** Start loading before the user reaches the very end. */
const ROOT_MARGIN = '400px'

/**
 * Calls `onVisible` whenever `target` scrolls into view; follows the element as it appears and
 * disappears. The observer only reports changes, so a target that stays visible is checked
 * again whenever `recheck` changes (e.g. after a page loaded that did not fill the screen).
 */
export function useIntersection(target: Ref<HTMLElement | null>, onVisible: () => void, recheck: WatchSource<unknown>): void {
	const observer = new IntersectionObserver((entries) => {
		if (entries.some((entry) => entry.isIntersecting)) {
			onVisible()
		}
	}, { rootMargin: ROOT_MARGIN })

	// Observing an element (again) makes the observer report its current state.
	function observe(element: HTMLElement | null): void {
		observer.disconnect()
		if (element !== null) {
			observer.observe(element)
		}
	}

	watch(target, observe, { flush: 'post' })
	watch(recheck, () => observe(target.value), { flush: 'post' })

	onBeforeUnmount(() => observer.disconnect())
}
