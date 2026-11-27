<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Place } from '../api/types.ts'

import CategoryIcon from './CategoryIcon.vue'
import CoverOverlay from './CoverOverlay.vue'
import PlaceCardCover from './PlaceCardCover.vue'
import { categoryName } from '../models/place.ts'

defineProps<{
	place: Place
}>()

/** The sidebar is wider than a card: its cover needs a sharper picture. */
const HERO_PREVIEW_SIZE = { width: 800, height: 600 }
const CATEGORY_ICON_SIZE = 16
</script>

<template>
	<CoverOverlay class="place-hero">
		<PlaceCardCover :place="place" :previewSize="HERO_PREVIEW_SIZE" />
		<template #top>
			<span class="place-hero__category">
				<CategoryIcon :category="place.category" :size="CATEGORY_ICON_SIZE" />
				{{ categoryName(place.category) }}
			</span>
			<span class="place-hero__actions">
				<slot name="actions" />
			</span>
		</template>
		<template #bottom>
			<h2 class="place-hero__name">
				{{ place.name }}
			</h2>
		</template>
	</CoverOverlay>
</template>

<style scoped lang="scss">
.place-hero {
	&__category {
		display: inline-flex;
		align-items: center;
		gap: var(--default-grid-baseline);
		padding: 0 calc(var(--default-grid-baseline) * 2);
		border-radius: var(--border-radius-pill);
		background-color: var(--color-main-background);
		color: var(--color-main-text);
		font-size: var(--font-size-small);
	}

	// The close button of the sidebar sits in this corner, over the cover.
	&__actions {
		margin-inline-end: calc(var(--default-clickable-area) + var(--default-grid-baseline));
		border-radius: var(--border-radius-pill);
		background-color: var(--color-main-background);
	}

	&__name {
		margin: 0;
		color: inherit; // Nextcloud colours headings; this one sits on the gradient.
		font-size: var(--font-size-xlarge, 1.4em);
		font-weight: bold;
	}
}
</style>
