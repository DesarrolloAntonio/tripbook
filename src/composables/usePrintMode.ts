/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'

/**
 * Tracks whether the page is being printed (via our Print button or the browser's Ctrl+P),
 * so collapsible sections expand and the map resizes to print dimensions before window.print().
 */
export function usePrintMode(beforePrint?: () => Promise<void> | void) {
	const printing = ref(false)

	function onBeforePrint(): void {
		if (document.body.classList.contains('tripbook-printing-dossier')) {
			return
		}
		printing.value = true
	}

	function onAfterPrint(): void {
		printing.value = false
	}

	onMounted(() => {
		window.addEventListener('beforeprint', onBeforePrint)
		window.addEventListener('afterprint', onAfterPrint)
	})

	onBeforeUnmount(() => {
		window.removeEventListener('beforeprint', onBeforePrint)
		window.removeEventListener('afterprint', onAfterPrint)
	})

	async function printTrip(): Promise<void> {
		printing.value = true
		await nextTick()
		try {
			await beforePrint?.()
			window.print()
		} finally {
			printing.value = false
		}
	}

	return { printing, printTrip }
}
