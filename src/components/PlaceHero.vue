<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Place } from '../api/types.ts'

import NcAppSidebarHeader from '@nextcloud/vue/components/NcAppSidebarHeader'
import CategoryBadge from './CategoryBadge.vue'
import CoverOverlay from './CoverOverlay.vue'
import PlaceCover from './PlaceCover.vue'
import { useCategoriesStore } from '../stores/categories.ts'
import { coverPreviewSize, HERO_PREVIEW_WIDTH } from '../utils/coverPreview.ts'

defineProps<{
	place: Place
}>()

const HERO_PREVIEW_SIZE = coverPreviewSize(HERO_PREVIEW_WIDTH)

const categories = useCategoriesStore()
</script>

<template>
	<CoverOverlay class="place-hero">
		<PlaceCover :place="place" :previewSize="HERO_PREVIEW_SIZE" />
		<template #top>
			<CategoryBadge :look="categories.lookOf(place.category)" />
			<span class="place-hero__actions">
				<slot name="actions" />
			</span>
		</template>
		<template #bottom>
			<!-- The sidebar focuses its header when it opens (and the `info` slot replaces its own). -->
			<NcAppSidebarHeader class="place-hero__name" :name="place.name" />
		</template>
	</CoverOverlay>
</template>

<style scoped lang="scss">
@use '../styles/cover.scss';

.place-hero {
	// The close button of the sidebar sits in this corner, over the cover.
	&__actions {
		@include cover.chip;
		margin-inline-end: calc(var(--default-clickable-area) + var(--default-grid-baseline));
	}

	&__name {
		margin: 0;
		color: inherit; // Nextcloud colours headings; this one sits on the gradient.
		font-size: cover.$title-size-hero;
		font-weight: bold;
	}
}
</style>
