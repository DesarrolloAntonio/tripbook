<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripFigures } from '../models/tripStops.ts'

import { computed } from 'vue'
import { n, t } from '../l10n.ts'
import { formatDistance } from '../utils/formatTravel.ts'

const props = defineProps<{
	figures: TripFigures
	estimatedDistance?: boolean
}>()

interface ShownFigure {
	text: string
	title?: string
}

/** Only what there is to tell: no days without dated photos, no distance without two located stops. */
const shown = computed<ShownFigure[]>(() => {
	const list: ShownFigure[] = []
	if (props.figures.days > 0) {
		list.push({ text: n('tripbook', '%n day', '%n days', props.figures.days) })
	}
	if (props.figures.distanceM !== null) {
		const formatted = formatDistance(props.figures.distanceM)
		list.push(props.estimatedDistance
			? {
					text: `≈ ${formatted}`,
					title: t('tripbook', 'Estimated straight-line distance while the route is calculated'),
				}
			: { text: formatted })
	}
	if (props.figures.stops > 0) {
		list.push({ text: n('tripbook', '%n stop', '%n stops', props.figures.stops) })
	}
	if (props.figures.photos > 0) {
		list.push({ text: n('tripbook', '%n photo', '%n photos', props.figures.photos) })
	}
	return list
})
</script>

<template>
	<ul v-if="shown.length > 0" class="trip-figures">
		<li v-for="figure in shown" :key="figure.text" :title="figure.title">
			{{ figure.text }}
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
