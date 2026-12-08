/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** Returns true on macOS / iOS where the copy shortcut uses ⌘ instead of Ctrl. */
export function isApplePlatform(): boolean {
	const platform = (navigator as { userAgentData?: { platform?: string } }).userAgentData?.platform
		?? navigator.platform
		?? ''
	return /mac|iphone|ipad|ipod/i.test(platform) || /mac os x|iphone|ipad|ipod/i.test(navigator.userAgent)
}

/**
 * Copies text to the clipboard. Uses the Clipboard API in secure contexts, and falls back to
 * selecting an existing visible input inside the current dialog (avoiding focus-trap loss)
 * on plain HTTP origins. Returns false when the browser refuses both.
 */
export async function copyToClipboard(text: string, input?: HTMLInputElement | null): Promise<boolean> {
	if (window.isSecureContext && navigator.clipboard?.writeText !== undefined) {
		try {
			await navigator.clipboard.writeText(text)
			return true
		} catch {
			// Fall through to input selection fallback.
		}
	}
	if (input !== null && input !== undefined) {
		input.focus()
		input.select()
		input.setSelectionRange(0, text.length)
		try {
			return document.execCommand('copy')
		} catch {
			return false
		}
	}
	return false
}
