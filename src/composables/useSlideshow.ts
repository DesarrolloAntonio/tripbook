/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Ref } from 'vue'

import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

/** How long each slide stays before the next one. */
export const SLIDE_INTERVAL_MS = 6000

const REDUCED_MOTION = '(prefers-reduced-motion: reduce)'

/**
 * The current slide of `count` slides, advanced on a timer. The timer holds while the pointer or
 * the focus is on the slideshow (call `hold`/`release`), while the page is hidden, and always
 * for users who ask for reduced motion: they move with `show` only.
 */
export function useSlideshow(count: Ref<number>, intervalMs = SLIDE_INTERVAL_MS) {
	const index = ref(0)
	const held = ref(false)
	const paused = ref(false)
	const timed = ref(false)
	let timer: ReturnType<typeof setInterval> | undefined

	function show(slide: number): void {
		index.value = count.value === 0 ? 0 : (slide + count.value) % count.value
	}

	function advance(): void {
		if (!held.value && !paused.value && !document.hidden) {
			show(index.value + 1)
		}
	}

	// A slide that is gone (fewer places) must not leave the index past the end.
	watch(count, () => show(index.value))

	onMounted(() => {
		if (!window.matchMedia?.(REDUCED_MOTION).matches) {
			timer = setInterval(advance, intervalMs)
			timed.value = true
		}
	})
	onBeforeUnmount(() => clearInterval(timer))

	return {
		index,
		paused,
		/** The slides change by themselves right now, not at the user's hand. */
		rotating: computed(() => timed.value && !held.value && !paused.value),
		show,
		togglePause: () => { paused.value = !paused.value },
		hold: () => { held.value = true },
		release: () => { held.value = false },
	}
}
