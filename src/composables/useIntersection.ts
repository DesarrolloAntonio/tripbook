/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Ref } from 'vue'

import { onBeforeUnmount, watch } from 'vue'

/** Start loading before the user reaches the very end. */
const ROOT_MARGIN = '400px'

/** Calls `onVisible` whenever `target` scrolls into view; follows the element as it appears and disappears. */
export function useIntersection(target: Ref<HTMLElement | null>, onVisible: () => void): void {
	const observer = new IntersectionObserver((entries) => {
		if (entries.some((entry) => entry.isIntersecting)) {
			onVisible()
		}
	}, { rootMargin: ROOT_MARGIN })

	watch(target, (element) => {
		observer.disconnect()
		if (element !== null) {
			observer.observe(element)
		}
	}, { flush: 'post' })

	onBeforeUnmount(() => observer.disconnect())
}
