<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { defineAsyncComponent } from 'vue'
import NcContent from '@nextcloud/vue/components/NcContent'
import AppNavigation from './components/AppNavigation.vue'
import { useUiStore } from './stores/ui.ts'

// Only needed once a place is opened; keeps the markdown renderer out of the first load.
const PlaceSidebar = defineAsyncComponent(() => import('./components/PlaceSidebar.vue'))

const ui = useUiStore()
</script>

<template>
	<NcContent appName="tripbook">
		<AppNavigation />
		<RouterView />
		<PlaceSidebar v-if="ui.sidebarPlaceId" :placeId="ui.sidebarPlaceId" />
	</NcContent>
</template>
