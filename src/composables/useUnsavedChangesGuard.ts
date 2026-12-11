/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { onScopeDispose, ref } from 'vue'
import { useRouter } from 'vue-router'

/**
 * Holds every navigation (and warns on tab close/reload via `beforeunload`) while `hasChanges()`
 * until the user answers: `asking` opens the question, `discard` lets the navigation through and
 * `keep` cancels it. `release` ends the guard once the changes are saved.
 */
export function useUnsavedChangesGuard(hasChanges: () => boolean) {
	const router = useRouter()
	const asking = ref(false)
	let released = false
	let answer: (leave: boolean) => void = () => {}

	const removeGuard = router.beforeEach(() => {
		if (released || !hasChanges()) {
			return true
		}
		// A navigation that starts while another waits takes over the question.
		answer(false)
		asking.value = true
		return new Promise<boolean>((resolve) => {
			answer = resolve
		})
	})

	function onBeforeUnload(event: BeforeUnloadEvent): void {
		if (released || !hasChanges()) {
			return
		}
		event.preventDefault()
		event.returnValue = ''
	}
	window.addEventListener('beforeunload', onBeforeUnload)

	onScopeDispose(() => {
		removeGuard()
		window.removeEventListener('beforeunload', onBeforeUnload)
	})

	function decide(leave: boolean): void {
		asking.value = false
		answer(leave)
		answer = () => {}
	}

	return {
		asking,
		discard: () => decide(true),
		keep: () => decide(false),
		release: () => {
			released = true
		},
	}
}
