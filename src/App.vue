<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import NcContent from '@nextcloud/vue/components/NcContent'
import AppNavigation from './components/AppNavigation.vue'
import PlaceSidebar from './components/PlaceSidebar.vue'
import { useUiStore } from './stores/ui.ts'

const ui = useUiStore()
</script>

<template>
	<NcContent appName="tripbook">
		<AppNavigation />
		<RouterView />
		<PlaceSidebar v-if="ui.sidebarPlaceId" :placeId="ui.sidebarPlaceId" />
	</NcContent>
</template>
