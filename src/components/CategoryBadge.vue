<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { CategoryLook } from '../models/category.ts'

import CategoryIcon from './CategoryIcon.vue'
import { BADGE_ICON_SIZE } from '../models/ui.ts'

defineProps<{
	look: CategoryLook
}>()
</script>

<template>
	<span class="category-badge">
		<CategoryIcon :look="look" :size="BADGE_ICON_SIZE" />
		{{ look.label }}
	</span>
</template>

<style scoped lang="scss">
@use '../styles/cover.scss';

.category-badge {
	@include cover.badge;
}
</style>
