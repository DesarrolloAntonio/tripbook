<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Component } from 'vue'
import type { Category } from '../api/types.ts'

import BedIcon from 'vue-material-design-icons/Bed.vue'
import CastleIcon from 'vue-material-design-icons/Castle.vue'
import CompassIcon from 'vue-material-design-icons/Compass.vue'
import HikingIcon from 'vue-material-design-icons/Hiking.vue'
import MapMarkerIcon from 'vue-material-design-icons/MapMarkerOutline.vue'

defineProps<{
	category: Category
	size?: number
}>()

const ICONS: Record<Category, Component> = {
	general: MapMarkerIcon,
	place: CastleIcon,
	hotel: BedIcon,
	tour: CompassIcon,
	route: HikingIcon,
}
</script>

<template>
	<component :is="ICONS[category]" :size="size ?? 20" />
</template>
