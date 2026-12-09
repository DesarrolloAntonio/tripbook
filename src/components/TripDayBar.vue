<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { StopDay } from '../models/tripStops.ts'

import { computed } from 'vue'
import { t } from '../l10n.ts'
import { ALL_DAYS, dayHeading, dayKey, dayShortLabel } from '../utils/stopLabels.ts'

const props = defineProps<{
	days: readonly StopDay[]
	/** Selected day key, or `ALL_DAYS` to show the whole trip. */
	selected: string
}>()

const emit = defineEmits<{
	select: [key: string]
}>()

const firstDate = computed(() => props.days[0]?.date ?? null)
</script>

<template>
	<nav class="trip-day-bar" :aria-label="t('tripbook', 'Days of the trip')">
		<button
			type="button"
			class="trip-day-bar__day"
			:class="{ 'trip-day-bar__day--active': props.selected === ALL_DAYS }"
			:aria-pressed="props.selected === ALL_DAYS"
			@click="emit('select', ALL_DAYS)">
			{{ t('tripbook', 'All days') }}
		</button>
		<button
			v-for="day in props.days"
			:key="dayKey(day.date)"
			type="button"
			class="trip-day-bar__day"
			:class="{ 'trip-day-bar__day--active': props.selected === dayKey(day.date) }"
			:aria-pressed="props.selected === dayKey(day.date)"
			:title="dayHeading(firstDate, day)"
			@click="emit('select', dayKey(day.date))">
			{{ dayShortLabel(firstDate, day) }}
		</button>
	</nav>
</template>

<style scoped lang="scss">
.trip-day-bar {
	position: sticky;
	top: 0;
	z-index: 2;
	display: flex;
	gap: calc(var(--default-grid-baseline) * 2);
	padding-block: calc(var(--default-grid-baseline) * 2);
	padding-inline: var(--trip-day-bar-inset, 0) 0;
	overflow-x: auto;
	border-bottom: 1px solid var(--color-border);
	background: var(--color-main-background);

	&__day {
		flex-shrink: 0;
		height: auto;
		min-height: calc(var(--default-grid-baseline) * 8);
		padding: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 3);
		margin: 0;
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-pill);
		background: var(--color-main-background);
		color: var(--color-main-text);
		font-weight: normal;
		white-space: nowrap;
		cursor: pointer;

		&:hover {
			background: var(--color-background-hover);
		}

		&:focus-visible {
			outline: 2px solid var(--color-main-text);
			outline-offset: 2px;
		}

		&--active {
			border-color: var(--color-primary-element);
			background: var(--color-primary-element);
			color: var(--color-primary-element-text);
			font-weight: bold;

			&:hover,
			&:focus,
			&:focus-visible {
				border-color: var(--color-primary-element-hover, var(--color-primary-element));
				background: var(--color-primary-element-hover, var(--color-primary-element));
				color: var(--color-primary-element-text);
			}
		}
	}
}
</style>
