/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { AutofillDraft, AutofillSource } from '../api/types.ts'

import { getLanguage } from '@nextcloud/l10n'
import { onScopeDispose, ref } from 'vue'
import { getAutofill, startAutofill } from '../api/autofill.ts'
import { ApiError } from '../api/http.ts'
import { t } from '../l10n.ts'
import { reportError } from '../reportError.ts'

export const POLL_INTERVAL_MS = 1500
/** How long to wait for a draft before offering to keep waiting: background jobs may run late. */
export const POLL_TIMEOUT_MS = 120_000

/** The `errors.autofill` of the server's 403 when the administrator turned the autofill off. */
const DISABLED_ERROR = 'disabled'

export type AutofillStatus = 'idle' | 'running' | 'done' | 'failed' | 'timedOut' | 'disabled'

/** The language of the page without its region: "es-ES" → "es". */
function pageLanguage(): string {
	return getLanguage().split(/[-_]/)[0] ?? 'en'
}

/**
 * Drafts a place from the web: starts the server's job and polls it every {@link POLL_INTERVAL_MS}
 * (one request at a time) for at most {@link POLL_TIMEOUT_MS}; then `keepWaiting` polls the same
 * job for as long again. `onDone` gets the finished draft. A new `start`, `cancel` or the end of
 * the calling scope abandons the job being polled.
 */
export function useAutofill(onDone: (draft: AutofillDraft) => void) {
	const status = ref<AutofillStatus>('idle')
	const sources = ref<AutofillSource[]>([])
	// Tells a poll loop that it was abandoned: each start has its own number.
	let run = 0
	let timer: ReturnType<typeof setTimeout> | undefined
	let wakeUp: (() => void) | undefined
	// The job that took too long, which `keepWaiting` follows again.
	let overdueId: string | undefined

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

	/** Abandons the job being polled and starts a new run. */
	function begin(): number {
		cancel()
		overdueId = undefined
		status.value = 'running'
		return run
	}

	async function start(query: string): Promise<void> {
		const thisRun = begin()
		sources.value = []
		await follow(thisRun, async () => (await startAutofill(query.trim(), pageLanguage())).id)
	}

	/** Polls a job that took too long for another {@link POLL_TIMEOUT_MS}. */
	async function keepWaiting(): Promise<void> {
		const id = overdueId
		if (status.value !== 'timedOut' || id === undefined) {
			return
		}
		await follow(begin(), async () => id)
	}

	async function follow(thisRun: number, jobId: () => Promise<string>): Promise<void> {
		try {
			const id = await jobId()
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
		const deadline = Date.now() + POLL_TIMEOUT_MS
		while (Date.now() < deadline) {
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
		overdueId = id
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
		if (error instanceof ApiError && error.errors?.autofill === DISABLED_ERROR) {
			status.value = 'disabled'
			return
		}
		status.value = 'failed'
		reportError(t('tripbook', 'Could not fill in from the web'), error)
	}

	onScopeDispose(cancel)

	return { status, sources, start, keepWaiting, cancel }
}
