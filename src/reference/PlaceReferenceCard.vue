<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PlaceReference } from './placeReference.ts'

import CarIcon from 'vue-material-design-icons/Car.vue'
import ImageOffIcon from 'vue-material-design-icons/ImageOffOutline.vue'
import MapMarkerIcon from 'vue-material-design-icons/MapMarkerOutline.vue'
import CategoryBadge from '../components/CategoryBadge.vue'
import RatingStars from '../components/RatingStars.vue'
import { categoryLook } from '../models/category.ts'
import { ICON_SIZE } from '../models/ui.ts'

defineProps<{
	place: PlaceReference
}>()
</script>

<template>
	<a class="place-reference" :href="place.url">
		<img
			v-if="place.coverUrl !== null"
			class="place-reference__cover"
			:src="place.coverUrl"
			alt=""
			loading="lazy">
		<div
			v-else
			class="place-reference__cover place-reference__cover--empty"
			aria-hidden="true">
			<ImageOffIcon :size="ICON_SIZE" />
		</div>
		<div class="place-reference__body">
			<strong class="place-reference__name">{{ place.name }}</strong>
			<span v-if="place.locationText" class="place-reference__fact">
				<MapMarkerIcon :size="ICON_SIZE" />
				{{ place.locationText }}
			</span>
			<span v-if="place.driveTime" class="place-reference__fact">
				<CarIcon :size="ICON_SIZE" />
				{{ place.driveTime }}
			</span>
			<span class="place-reference__badges">
				<CategoryBadge :look="categoryLook(place.category, place.customCategory ?? undefined)" />
				<RatingStars v-if="place.rating !== null" :rating="place.rating" />
			</span>
		</div>
	</a>
</template>

<style scoped lang="scss">
$cover-width: 120px;

.place-reference {
	display: flex;
	gap: calc(var(--default-grid-baseline) * 3);
	overflow: hidden;
	border: 2px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	text-decoration: none;

	&:hover,
	&:focus-visible {
		border-color: var(--color-primary-element);
	}

	&__cover {
		flex: 0 0 $cover-width;
		width: $cover-width;
		object-fit: cover;
		background-color: var(--color-background-dark);

		&--empty {
			display: flex;
			align-items: center;
			justify-content: center;
			color: var(--color-text-maxcontrast);
		}
	}

	&__body {
		display: flex;
		flex-direction: column;
		min-width: 0;
		gap: var(--default-grid-baseline);
		padding: calc(var(--default-grid-baseline) * 2) calc(var(--default-grid-baseline) * 2) calc(var(--default-grid-baseline) * 2) 0;
	}

	&__name {
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	&__fact {
		display: flex;
		align-items: center;
		gap: var(--default-grid-baseline);
		color: var(--color-text-maxcontrast);
	}

	&__badges {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
	}
}
</style>
