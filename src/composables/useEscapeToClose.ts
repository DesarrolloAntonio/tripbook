/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Ref } from 'vue'

import { onBeforeUnmount, onMounted } from 'vue'

/**
 * Ensures pressing Escape always closes the bound dialog model, even when focus sits inside
 * native inputs or read-only fields where NcModal's focus trap may not catch the hotkey.
 */
export function useEscapeToClose(open: Ref<boolean>): void {
	function onKeyDown(event: KeyboardEvent): void {
		if (event.key === 'Escape' && open.value) {
			open.value = false
		}
	}

	onMounted(() => {
		window.addEventListener('keydown', onKeyDown)
	})

	onBeforeUnmount(() => {
		window.removeEventListener('keydown', onKeyDown)
	})
}
