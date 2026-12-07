<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripReference } from './tripReference.ts'

import { computed } from 'vue'
import TripIcon from 'vue-material-design-icons/BagSuitcaseOutline.vue'
import CalendarIcon from 'vue-material-design-icons/CalendarRangeOutline.vue'
import MapIcon from 'vue-material-design-icons/MapOutline.vue'
import { n, t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'

const props = defineProps<{
	trip: TripReference
}>()

const meta = computed(() => {
	const parts: string[] = []
	if (props.trip.stopCount > 0) {
		parts.push(n('tripbook', '%n stop', '%n stops', props.trip.stopCount))
	}
	if (props.trip.photoCount > 0) {
		parts.push(n('tripbook', '%n photo', '%n photos', props.trip.photoCount))
	}
	return parts.join(' · ')
})
</script>

<template>
	<a class="trip-reference" :href="trip.url">
		<img
			v-if="trip.coverUrl !== null"
			class="trip-reference__cover"
			:src="trip.coverUrl"
			alt=""
			loading="lazy">
		<div
			v-else
			class="trip-reference__cover trip-reference__cover--empty"
			aria-hidden="true">
			<MapIcon v-if="trip.planned" :size="ICON_SIZE" />
			<TripIcon v-else :size="ICON_SIZE" />
		</div>
		<div class="trip-reference__body">
			<strong class="trip-reference__name">{{ trip.name }}</strong>
			<span v-if="trip.dateRange" class="trip-reference__fact">
				<CalendarIcon :size="ICON_SIZE" />
				{{ trip.dateRange }}
			</span>
			<span v-if="meta" class="trip-reference__fact">
				{{ meta }}
			</span>
			<span v-if="trip.planned" class="trip-reference__badge">
				{{ t('tripbook', 'Planned') }}
			</span>
		</div>
	</a>
</template>

<style scoped lang="scss">
$cover-width: 120px;

.trip-reference {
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
		align-items: flex-start;
		min-width: 0;
		gap: var(--default-grid-baseline);
		padding: calc(var(--default-grid-baseline) * 2) calc(var(--default-grid-baseline) * 2) calc(var(--default-grid-baseline) * 2) 0;
	}

	&__name {
		max-width: 100%;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	&__fact {
		display: flex;
		align-items: center;
		gap: var(--default-grid-baseline);
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
	}

	&__badge {
		padding: 0 calc(var(--default-grid-baseline) * 2);
		border-radius: var(--border-radius-pill);
		background-color: var(--color-primary-element-light);
		color: var(--color-main-text);
		font-size: var(--font-size-small);
	}
}
</style>
