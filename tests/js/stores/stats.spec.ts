/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { getStats } from '../../../src/api/stats.ts'
import { reportError } from '../../../src/reportError.ts'
import { useStatsStore } from '../../../src/stores/stats.ts'
import { someStats } from '../fixtures.ts'

vi.mock('../../../src/api/stats.ts')
vi.mock('../../../src/reportError.ts')

describe('stats store', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
	})

	it('loads the counters', async () => {
		vi.mocked(getStats).mockResolvedValue(someStats({ all: 3 }))
		const stats = useStatsStore()

		await stats.load()

		expect(stats.stats?.all).toBe(3)
	})

	it('lets load failures through to the caller', async () => {
		vi.mocked(getStats).mockRejectedValue(new Error('offline'))

		await expect(useStatsStore().load()).rejects.toThrow('offline')
	})

	it('reports a failed reload instead of throwing', async () => {
		const failure = new Error('offline')
		vi.mocked(getStats).mockRejectedValue(failure)

		await useStatsStore().reload()

		expect(reportError).toHaveBeenCalledWith('Could not update the counters', failure)
	})
})
