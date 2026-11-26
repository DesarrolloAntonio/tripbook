/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Stats } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { defineStore } from 'pinia'
import { ref } from 'vue'
import { getStats } from '../api/stats.ts'
import { reportError } from '../notifications.ts'

/** The counters of the navigation (unfiltered counts of the user's places). */
export const useStatsStore = defineStore('stats', () => {
	const stats = ref<Stats | null>(null)

	async function load(): Promise<void> {
		stats.value = await getStats()
	}

	/** Refreshes the counters after a write; a failure is reported, not thrown, as the write itself succeeded. */
	async function reload(): Promise<void> {
		try {
			await load()
		} catch (error) {
			reportError(t('tripbook', 'Could not update the counters'), error)
		}
	}

	return { stats, load, reload }
})
