<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcContent from '@nextcloud/vue/components/NcContent'
import AppNavigation from './components/AppNavigation.vue'
import { useUiStore } from './stores/ui.ts'
import { lazyComponent } from './utils/lazyComponent.ts'

// Each is only needed once opened: the sidebar brings the markdown renderer, the form and the
// settings the map picker.
const PlaceSidebar = lazyComponent(() => import('./components/PlaceSidebar.vue'), t('tripbook', 'Could not load the place details'))
const PlaceFormModal = lazyComponent(() => import('./components/PlaceFormModal.vue'), t('tripbook', 'Could not load the place form'))
const SettingsDialog = lazyComponent(() => import('./components/SettingsDialog.vue'), t('tripbook', 'Could not load the settings'))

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
