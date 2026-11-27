/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { GeocodeResult, Home } from '../api/types.ts'
import type { LatLon } from '../utils/geo.ts'

import { showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'
import { photoFolderError } from '../models/photoFolder.ts'
import { reportError } from '../reportError.ts'
import { useSettingsStore } from '../stores/settings.ts'

function sameHome(a: Home | null, b: Home | null): boolean {
	return a === b || (a !== null && b !== null && a.lat === b.lat && a.lon === b.lon && a.label === b.label)
}

/** The settings dialog's drafts of the home and the photo folder, and saving each of them. */
export function useSettingsForm() {
	const store = useSettingsStore()
	const loading = ref(true)
	const saving = ref(false)
	const home = ref<Home | null>(null)
	const photoFolder = ref('')

	const homeChanged = computed(() => !sameHome(home.value, store.settings?.home ?? null))
	const photoFolderChanged = computed(() => photoFolder.value !== store.settings?.photoFolder)
	const photoFolderMessage = computed(() => photoFolderError(photoFolder.value))

	/** Loads the saved settings into the drafts. */
	async function load(): Promise<void> {
		try {
			await store.load()
			home.value = store.settings?.home ?? null
			photoFolder.value = store.settings?.photoFolder ?? ''
			loading.value = false
		} catch (error) {
			reportError(t('tripbook', 'Could not load the settings'), error)
		}
	}

	function chooseHome(result: GeocodeResult): void {
		home.value = { lat: result.lat, lon: result.lon, label: result.label }
	}

	function pickHome(point: LatLon): void {
		home.value = { ...point, label: null }
	}

	function clearHome(): void {
		home.value = null
	}

	async function save(changes: Parameters<typeof store.update>[0]): Promise<void> {
		saving.value = true
		try {
			await store.update(changes)
			showSuccess(t('tripbook', 'Settings saved'))
		} catch (error) {
			reportError(t('tripbook', 'Could not save the settings'), error)
		} finally {
			saving.value = false
		}
	}

	return {
		loading,
		saving,
		home,
		photoFolder,
		homeChanged,
		photoFolderChanged,
		photoFolderMessage,
		load,
		chooseHome,
		pickHome,
		clearHome,
		saveHome: () => save({ home: home.value }),
		savePhotoFolder: () => save({ photoFolder: photoFolder.value }),
	}
}
