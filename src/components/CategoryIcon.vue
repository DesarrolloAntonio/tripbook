<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { CategoryLook } from '../models/category.ts'

import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import { lookCssColor } from '../models/category.ts'

defineProps<{
	look: CategoryLook
	size?: number
}>()
</script>

<template>
	<span
		v-if="look.emoji !== null"
		class="category-icon-emoji"
		:style="{ fontSize: `${size ?? 20}px` }"
		aria-hidden="true">{{ look.emoji }}</span>
	<NcIconSvgWrapper
		v-else
		:path="look.iconPath"
		:size="size ?? 20"
		:style="{ color: lookCssColor(look) }"
		inline />
</template>

<style scoped lang="scss">
.category-icon-emoji {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	line-height: 1;
}
</style>
