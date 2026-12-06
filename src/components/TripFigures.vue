<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripFigures } from '../models/tripStops.ts'

import { n } from '@nextcloud/l10n'
import { computed } from 'vue'
import { formatDistance } from '../utils/formatTravel.ts'

const props = defineProps<{
	figures: TripFigures
}>()

/** Only what there is to tell: no days without dated photos, no distance without two located stops. */
const shown = computed(() => [
	props.figures.days > 0 ? n('tripbook', '%n day', '%n days', props.figures.days) : null,
	props.figures.distanceM !== null ? formatDistance(props.figures.distanceM) : null,
	props.figures.stops > 0 ? n('tripbook', '%n stop', '%n stops', props.figures.stops) : null,
	props.figures.photos > 0 ? n('tripbook', '%n photo', '%n photos', props.figures.photos) : null,
].filter((figure) => figure !== null))
</script>

<template>
	<ul v-if="shown.length > 0" class="trip-figures">
		<li v-for="figure in shown" :key="figure">
			{{ figure }}
		</li>
	</ul>
</template>

<style scoped lang="scss">
.trip-figures {
	display: flex;
	flex-wrap: wrap;
	gap: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 6);
	font-weight: bold;
}
</style>
