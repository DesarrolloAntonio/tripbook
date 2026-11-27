/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { AutofillDraft, AutofillSource } from '../api/types.ts'

import { getLanguage, t } from '@nextcloud/l10n'
import { onScopeDispose, ref } from 'vue'
import { getAutofill, startAutofill } from '../api/autofill.ts'
import { ApiError } from '../api/http.ts'
import { reportError } from '../reportError.ts'

export const POLL_INTERVAL_MS = 1500
export const POLL_TIMEOUT_MS = 60_000
const MAX_POLLS = POLL_TIMEOUT_MS / POLL_INTERVAL_MS

/** The server answers 409 when the administrator turned the autofill off. */
const DISABLED_STATUS = 409

export type AutofillStatus = 'idle' | 'running' | 'done' | 'failed' | 'timedOut' | 'disabled'

/** The language of the page without its region: "es-ES" → "es". */
function pageLanguage(): string {
	return getLanguage().split(/[-_]/)[0] ?? 'en'
}

/**
 * Drafts a place from the web: starts the server's job and polls it every {@link POLL_INTERVAL_MS}
 * (one request at a time) for at most {@link POLL_TIMEOUT_MS}. `onDone` gets the finished draft.
 * A new `start`, `cancel` or the end of the calling scope abandons the job being polled.
 */
export function useAutofill(onDone: (draft: AutofillDraft) => void) {
	const status = ref<AutofillStatus>('idle')
	const sources = ref<AutofillSource[]>([])
	// Tells a poll loop that it was abandoned: each start has its own number.
	let run = 0
	let timer: ReturnType<typeof setTimeout> | undefined
	let wakeUp: (() => void) | undefined

	/** Resolves after the poll interval, or at once when cancelled. */
	function pause(): Promise<void> {
		return new Promise((resolve) => {
			wakeUp = resolve
			timer = setTimeout(resolve, POLL_INTERVAL_MS)
		})
	}

	function cancel(): void {
		run++
		clearTimeout(timer)
		wakeUp?.()
		if (status.value === 'running') {
			status.value = 'idle'
		}
	}

	async function start(query: string): Promise<void> {
		cancel()
		const thisRun = run
		status.value = 'running'
		sources.value = []
		try {
			const { id } = await startAutofill(query.trim(), pageLanguage())
			if (thisRun === run) {
				await pollUntilSettled(id, thisRun)
			}
		} catch (error) {
			if (thisRun === run) {
				fail(error)
			}
		}
	}

	async function pollUntilSettled(id: string, thisRun: number): Promise<void> {
		for (let poll = 0; poll < MAX_POLLS; poll++) {
			await pause()
			if (thisRun !== run) {
				return
			}
			const result = await getAutofill(id)
			if (thisRun !== run) {
				return
			}
			if (result.status !== 'running') {
				settle(result.status, result.draft, result.sources)
				return
			}
		}
		status.value = 'timedOut'
	}

	function settle(outcome: 'done' | 'failed', draft: AutofillDraft | null, found: AutofillSource[]): void {
		if (outcome === 'done' && draft !== null) {
			sources.value = found
			status.value = 'done'
			onDone(draft)
		} else {
			status.value = 'failed'
		}
	}

	function fail(error: unknown): void {
		if (error instanceof ApiError && error.status === DISABLED_STATUS) {
			status.value = 'disabled'
			return
		}
		status.value = 'failed'
		reportError(t('tripbook', 'Could not fill in from the web'), error)
	}

	onScopeDispose(cancel)

	return { status, sources, start, cancel }
}
