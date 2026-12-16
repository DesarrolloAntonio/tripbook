<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { RouteLeg } from '../api/types.ts'
import type { TripStop } from '../models/tripStops.ts'

import { computed } from 'vue'
import { legBetween } from '../models/tripStops.ts'
import { legText, transferLegText } from '../utils/stopLabels.ts'

const props = defineProps<{
	from: TripStop
	to: TripStop
	routeLeg?: RouteLeg | null
	/** Inter-day arrival leg from the previous day's last stop to this day's first stop. */
	transfer?: boolean
}>()

/** How long and how far it was between the two stops; null when neither is known. */
const text = computed(() => {
	const leg = legBetween(props.from, props.to, props.routeLeg)
	return props.transfer ? transferLegText(leg) : legText(leg)
})
</script>

<template>
	<p v-if="!props.transfer || text !== null" class="trip-leg">
		{{ text }}
	</p>
</template>

<style scoped lang="scss">
@use '../styles/timeline.scss';

// The rail goes on between two stops also when there is nothing to tell about the way.
.trip-leg {
	@include timeline.rail(dashed);
	display: flex;
	align-items: center;
	min-height: calc(var(--default-grid-baseline) * 9);
	margin: 0;
	padding-inline-start: calc(timeline.$marker + timeline.$gap);
	color: var(--color-text-maxcontrast);
}
</style>
