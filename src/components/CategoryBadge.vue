<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Category } from '../api/types.ts'

import CategoryIcon from './CategoryIcon.vue'
import { categoryName } from '../models/place.ts'
import { BADGE_ICON_SIZE } from '../models/ui.ts'

defineProps<{
	category: Category
}>()
</script>

<template>
	<span class="category-badge">
		<CategoryIcon :category="category" :size="BADGE_ICON_SIZE" />
		{{ categoryName(category) }}
	</span>
</template>

<style scoped lang="scss">
@use '../styles/cover.scss';

.category-badge {
	@include cover.badge;
}
</style>
