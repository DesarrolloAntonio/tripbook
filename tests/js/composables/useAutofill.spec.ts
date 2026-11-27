/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Autofill, AutofillDraft } from '../../../src/api/types.ts'

import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { effectScope } from 'vue'
import { getAutofill, startAutofill } from '../../../src/api/autofill.ts'
import { ApiError } from '../../../src/api/http.ts'
import { POLL_INTERVAL_MS, POLL_TIMEOUT_MS, useAutofill } from '../../../src/composables/useAutofill.ts'

vi.mock('@nextcloud/dialogs')
vi.mock('../../../src/api/autofill.ts')

const DRAFT: AutofillDraft = {
	name: 'Eiffel Tower',
	latitude: 48.8584,
	longitude: 2.2945,
	locationText: 'Paris, France',
	category: 'place',
	description: null,
	tags: [],
	link: null,
	photoSuggestions: [],
	fieldSources: { name: 'osm' },
}

const RUNNING: Autofill = { status: 'running', draft: null, sources: [] }
const DONE: Autofill = { status: 'done', draft: DRAFT, sources: [{ kind: 'osm', url: 'https://osm.example/1' }] }

function setUp() {
	const onDone = vi.fn()
	const scope = effectScope()
	const autofill = scope.run(() => useAutofill(onDone))
	if (autofill === undefined) {
		throw new Error('The scope did not run')
	}
	return { autofill, onDone, scope }
}

async function tick(ms = POLL_INTERVAL_MS): Promise<void> {
	await vi.advanceTimersByTimeAsync(ms)
	await flushPromises()
}

describe('useAutofill', () => {
	beforeEach(() => {
		vi.useFakeTimers()
		vi.resetAllMocks()
		vi.mocked(startAutofill).mockResolvedValue({ id: 'job-1' })
	})

	afterEach(() => {
		vi.useRealTimers()
	})

	it('polls every interval and hands over the draft when it is done', async () => {
		vi.mocked(getAutofill).mockResolvedValueOnce(RUNNING).mockResolvedValueOnce(DONE)
		const { autofill, onDone } = setUp()

		void autofill.start(' Eiffel Tower ')
		await flushPromises()
		expect(startAutofill).toHaveBeenCalledWith('Eiffel Tower', expect.any(String))
		expect(autofill.status.value).toBe('running')
		await tick()
		expect(getAutofill).toHaveBeenCalledTimes(1)
		await tick()

		expect(getAutofill).toHaveBeenCalledTimes(2)
		expect(autofill.status.value).toBe('done')
		expect(autofill.sources.value).toEqual(DONE.sources)
		expect(onDone).toHaveBeenCalledWith(DRAFT)
		expect(vi.getTimerCount()).toBe(0)
	})

	it('stops polling when the job failed', async () => {
		vi.mocked(getAutofill).mockResolvedValue({ status: 'failed', draft: null, sources: [] })
		const { autofill, onDone } = setUp()

		void autofill.start('Nowhere')
		await flushPromises()
		await tick()
		await tick(POLL_TIMEOUT_MS)

		expect(autofill.status.value).toBe('failed')
		expect(getAutofill).toHaveBeenCalledTimes(1)
		expect(onDone).not.toHaveBeenCalled()
	})

	it('gives up after the timeout', async () => {
		vi.mocked(getAutofill).mockResolvedValue(RUNNING)
		const { autofill, onDone } = setUp()

		void autofill.start('Slow place')
		await flushPromises()
		await tick(POLL_TIMEOUT_MS)

		expect(autofill.status.value).toBe('timedOut')
		expect(getAutofill).toHaveBeenCalledTimes(POLL_TIMEOUT_MS / POLL_INTERVAL_MS)
		expect(onDone).not.toHaveBeenCalled()
		expect(vi.getTimerCount()).toBe(0)
	})

	it('does not poll again while a poll is still waiting for its answer', async () => {
		vi.mocked(getAutofill).mockImplementation(() => new Promise(() => {}))
		const { autofill } = setUp()

		void autofill.start('Slow server')
		await flushPromises()
		await tick(POLL_INTERVAL_MS * 5)

		expect(getAutofill).toHaveBeenCalledTimes(1)
	})

	it('cancels the polling and its timer', async () => {
		vi.mocked(getAutofill).mockResolvedValue(RUNNING)
		const { autofill } = setUp()

		void autofill.start('Eiffel Tower')
		await flushPromises()
		autofill.cancel()
		await tick(POLL_TIMEOUT_MS)

		expect(getAutofill).not.toHaveBeenCalled()
		expect(autofill.status.value).toBe('idle')
		expect(vi.getTimerCount()).toBe(0)
	})

	it('cancels when its scope ends, even before the job was started', async () => {
		let answerStart: (started: { id: string }) => void = () => {}
		vi.mocked(startAutofill).mockReturnValue(new Promise((resolve) => {
			answerStart = resolve
		}))
		const { autofill, scope } = setUp()

		const starting = autofill.start('Eiffel Tower')
		scope.stop()
		answerStart({ id: 'job-1' })
		await starting
		await tick(POLL_TIMEOUT_MS)

		expect(getAutofill).not.toHaveBeenCalled()
		expect(vi.getTimerCount()).toBe(0)
	})

	it('ignores the answers of an earlier search once a new one started', async () => {
		vi.mocked(startAutofill).mockResolvedValueOnce({ id: 'old' }).mockResolvedValueOnce({ id: 'new' })
		vi.mocked(getAutofill).mockResolvedValue(DONE)
		const { autofill, onDone } = setUp()

		void autofill.start('First')
		await flushPromises()
		void autofill.start('Second')
		await flushPromises()
		await tick()

		expect(getAutofill).toHaveBeenCalledTimes(1)
		expect(getAutofill).toHaveBeenCalledWith('new')
		expect(onDone).toHaveBeenCalledTimes(1)
	})

	it('keeps polling the same job when asked to keep waiting', async () => {
		vi.mocked(getAutofill).mockResolvedValue(RUNNING)
		const { autofill, onDone } = setUp()
		void autofill.start('Slow place')
		await flushPromises()
		await tick(POLL_TIMEOUT_MS)
		vi.mocked(getAutofill).mockResolvedValue(DONE)

		void autofill.keepWaiting()
		expect(autofill.status.value).toBe('running')
		await tick()

		expect(startAutofill).toHaveBeenCalledOnce()
		expect(getAutofill).toHaveBeenLastCalledWith('job-1')
		expect(autofill.status.value).toBe('done')
		expect(onDone).toHaveBeenCalledWith(DRAFT)
	})

	it('only keeps waiting for a job that took too long', async () => {
		const { autofill } = setUp()

		await autofill.keepWaiting()

		expect(getAutofill).not.toHaveBeenCalled()
		expect(autofill.status.value).toBe('idle')
	})

	it('reports that the autofill is turned off when the server says so', async () => {
		vi.mocked(startAutofill).mockRejectedValue(new ApiError(403, 'autofill disabled', undefined, { autofill: 'disabled' }))
		const { autofill } = setUp()

		void autofill.start('Eiffel Tower')
		await flushPromises()

		expect(autofill.status.value).toBe('disabled')
	})

	it('fails with an error toast when the request breaks', async () => {
		vi.mocked(startAutofill).mockRejectedValue(new ApiError(500, 'Server error'))
		const { autofill } = setUp()

		void autofill.start('Eiffel Tower')
		await flushPromises()

		expect(autofill.status.value).toBe('failed')
	})
})
