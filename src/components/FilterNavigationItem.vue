<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { NavigationFilter } from '../composables/useNavigationFilter.ts'

import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcCounterBubble from '@nextcloud/vue/components/NcCounterBubble'
import { useNavigationFilter } from '../composables/useNavigationFilter.ts'

const props = defineProps<{
	name: string
	filter: NavigationFilter
	count?: number
}>()

const navigation = useNavigationFilter()
</script>

<template>
	<!-- Key by counter presence: in @nextcloud/vue 9.15, NcAppNavigationItem's NcVNodes wrapper
	     for non-router-link items skips updating when a conditional #counter slot appears later. -->
	<NcAppNavigationItem
		:key="props.count ? 'counted' : 'empty'"
		:name="props.name"
		:active="navigation.isActive(props.filter)"
		:href="navigation.href(props.filter)"
		@click="navigation.follow($event, props.filter)">
		<template #icon>
			<slot name="icon" />
		</template>
		<template v-if="props.count" #counter>
			<NcCounterBubble :count="props.count" />
		</template>
		<template v-if="$slots.actions" #actions>
			<slot name="actions" />
		</template>
	</NcAppNavigationItem>
</template>
