<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { defineAsyncComponent } from 'vue'
import NcContent from '@nextcloud/vue/components/NcContent'
import AppNavigation from './components/AppNavigation.vue'
import { reportError } from './reportError.ts'
import { useUiStore } from './stores/ui.ts'

// Only needed once a place is opened; keeps the markdown renderer out of the first load.
const PlaceSidebar = defineAsyncComponent({
	loader: () => import('./components/PlaceSidebar.vue'),
	onError: (error, _retry, fail) => {
		reportError(t('tripbook', 'Could not load the place details'), error)
		fail()
	},
})

// Only needed once the form is opened; it brings the map picker with it.
const PlaceFormModal = defineAsyncComponent({
	loader: () => import('./components/PlaceFormModal.vue'),
	onError: (error, _retry, fail) => {
		reportError(t('tripbook', 'Could not load the place form'), error)
		fail()
	},
})

// Only needed once the settings are opened; it brings the map picker with it.
const SettingsDialog = defineAsyncComponent({
	loader: () => import('./components/SettingsDialog.vue'),
	onError: (error, _retry, fail) => {
		reportError(t('tripbook', 'Could not load the settings'), error)
		fail()
	},
})

const ui = useUiStore()
</script>

<template>
	<NcContent appName="tripbook">
		<AppNavigation />
		<RouterView />
		<PlaceSidebar v-if="ui.sidebarPlaceId" :placeId="ui.sidebarPlaceId" />
		<PlaceFormModal
			v-if="ui.placeForm"
			:key="ui.placeForm.placeId ?? 'new'"
			:placeId="ui.placeForm.placeId" />
		<SettingsDialog v-if="ui.settingsOpen" />
	</NcContent>
</template>
