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
	<!-- One line: a long name is cut, and shown whole on hover. -->
	<span class="category-badge" :title="look.label">
		<CategoryIcon :look="look" :size="BADGE_ICON_SIZE" />
		<span class="category-badge__label">{{ look.label }}</span>
	</span>
</template>

<style scoped lang="scss">
@use '../styles/cover.scss';

.category-badge {
	@include cover.badge;
	min-width: 0;
	max-width: 100%;

	&__label {
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}
}
</style>
