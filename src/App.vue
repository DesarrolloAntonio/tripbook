<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import NcContent from '@nextcloud/vue/components/NcContent'
import AppNavigation from './components/AppNavigation.vue'
</script>

<template>
	<NcContent appName="tripbook">
		<AppNavigation />
		<RouterView />
	</NcContent>
</template>
