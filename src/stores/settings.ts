/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PageConfig, Settings, SettingsChanges } from '../api/types.ts'

import { loadState } from '@nextcloud/initial-state'
import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { getSettings, updateSettings } from '../api/settings.ts'

/** The user's settings and the page configuration the server rendered into the page. */
export const useSettingsStore = defineStore('settings', () => {
	const config = loadState<PageConfig>('tripbook', 'config')
	const settings = ref<Settings | null>(null)

	// Until the settings are loaded, the page config knows whether a home is set.
	const homeSet = computed(() => settings.value === null ? config.homeSet : settings.value.home !== null)

	async function load(): Promise<void> {
		settings.value = await getSettings()
	}

	async function update(changes: SettingsChanges): Promise<void> {
		settings.value = await updateSettings(changes)
	}

	return { config, settings, homeSet, load, update }
})
