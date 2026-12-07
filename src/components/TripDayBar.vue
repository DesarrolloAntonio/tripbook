<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { StopDay } from '../models/tripStops.ts'

import { t } from '../l10n.ts'
import { dayHeading, dayShortLabel } from '../utils/stopLabels.ts'

const props = defineProps<{
	days: readonly StopDay[]
}>()

const emit = defineEmits<{
	/** Jump to the chosen day (null for undated). */
	select: [date: string | null]
}>()
</script>

<template>
	<nav class="trip-day-bar" :aria-label="t('tripbook', 'Days of the trip')">
		<button
			v-for="day in props.days"
			:key="day.date ?? 'undated'"
			type="button"
			class="trip-day-bar__day"
			:title="dayHeading(props.days, day)"
			@click="emit('select', day.date)">
			{{ dayShortLabel(props.days, day) }}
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
	padding: calc(var(--default-grid-baseline) * 2) 0;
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
	}
}
</style>
