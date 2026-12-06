/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { PageConfig, Settings } from '../../../src/api/types.ts'

import { loadState } from '@nextcloud/initial-state'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { getSettings, updateSettings } from '../../../src/api/settings.ts'
import { useSettingsStore } from '../../../src/stores/settings.ts'

vi.mock('@nextcloud/initial-state')
vi.mock('../../../src/api/settings.ts')

const CONFIG: PageConfig = {
	mapStyleUrl: 'https://tiles.openfreemap.org/styles/liberty',
	autofillEnabled: true,
	aiAvailable: false,
	homeSet: true,
	searchAsYouType: true,
	donationUrl: 'https://example.org/donate',
	repositoryUrl: 'https://example.org/repo',
	documentationUrl: 'https://example.org/docs',
	version: '1.2.3',
	photosEnabled: false,
	heicPreviews: true,
}

function settings(overrides: Partial<Settings> = {}): Settings {
	return { home: null, photoFolder: 'Tripbook', matchRadiusM: 300, version: 0, ...overrides }
}

describe('settings store', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.resetAllMocks()
		vi.mocked(loadState).mockReturnValue(CONFIG)
	})

	it('reads the page config from the initial state', () => {
		const store = useSettingsStore()

		expect(loadState).toHaveBeenCalledWith('tripbook', 'config')
		expect(store.config).toEqual(CONFIG)
	})

	it('knows whether a home is set from the config until the settings are loaded', async () => {
		vi.mocked(getSettings).mockResolvedValue(settings({ home: null }))
		const store = useSettingsStore()
		expect(store.homeSet).toBe(true)

		await store.load()

		expect(store.homeSet).toBe(false)
	})

	it('keeps the settings the server answers after an update', async () => {
		const home = { lat: 48.8584, lon: 2.2945, label: 'Paris' }
		vi.mocked(updateSettings).mockResolvedValue(settings({ home, version: 3 }))
		const store = useSettingsStore()

		await store.update({ home })

		expect(updateSettings).toHaveBeenCalledWith({ home })
		expect(store.settings).toMatchObject({ home, version: 3 })
		expect(store.homeSet).toBe(true)
	})
})
