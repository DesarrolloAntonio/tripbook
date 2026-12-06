<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripPhoto } from '../api/types.ts'
import type { TripDay } from '../models/trip.ts'

import { t } from '@nextcloud/l10n'
import { computed } from 'vue'
import TripPhotoTile from './TripPhotoTile.vue'
import { groupByDay } from '../models/trip.ts'
import { dayNumber, formatDay } from '../utils/formatTripDates.ts'

const props = defineProps<{
	photos: TripPhoto[]
}>()

const emit = defineEmits<{
	open: [photoId: string]
	/** A photo has no preview. */
	missing: []
}>()

const days = computed(() => groupByDay(props.photos))

function heading(day: TripDay): string {
	const first = days.value[0]?.date
	if (day.date === null || first === null || first === undefined) {
		return t('tripbook', 'Undated')
	}
	return t('tripbook', 'Day {number} · {date}', { number: dayNumber(first, day.date), date: formatDay(day.date) })
}
</script>

<template>
	<div class="trip-days">
		<section v-for="day in days" :key="day.date ?? 'undated'" class="trip-days__day">
			<h3>{{ heading(day) }}</h3>
			<ul class="trip-days__photos">
				<li v-for="photo in day.photos" :key="photo.id">
					<TripPhotoTile :photo="photo" @open="emit('open', $event)" @missing="emit('missing')" />
				</li>
			</ul>
		</section>
	</div>
</template>

<style scoped lang="scss">
.trip-days {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 6);

	h3 {
		margin: 0 0 calc(var(--default-grid-baseline) * 2);
		font-size: var(--default-font-size);
		font-weight: bold;
	}

	&__photos {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
		gap: calc(var(--default-grid-baseline) * 2);
	}
}
</style>
