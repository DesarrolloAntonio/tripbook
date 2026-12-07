<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { RouteLeg } from '../api/types.ts'
import type { TripStop } from '../models/tripStops.ts'

import { computed } from 'vue'
import { legBetween } from '../models/tripStops.ts'
import { legText } from '../utils/stopLabels.ts'

const props = defineProps<{
	from: TripStop
	to: TripStop
	routeLeg?: RouteLeg | null
}>()

/** How long and how far it was between the two stops; null when neither is known. */
const text = computed(() => legText(legBetween(props.from, props.to, props.routeLeg)))
</script>

<template>
	<p class="trip-leg">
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
