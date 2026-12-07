<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripPlaces } from '../api/types.ts'
import type { StopPlaceDecision } from '../models/stopPlaces.ts'
import type { TripStop as Stop, StopDay } from '../models/tripStops.ts'

import { computed } from 'vue'
import TripLeg from './TripLeg.vue'
import TripPhotoGrid from './TripPhotoGrid.vue'
import TripStop from './TripStop.vue'
import { t } from '../l10n.ts'
import { placeOfStop } from '../models/stopPlaces.ts'
import { dayNumber, formatDay } from '../utils/formatTripDates.ts'

const props = defineProps<{
	days: StopDay[]
	/** The places the stops were at or probably were at; null while they are not known. */
	places: TripPlaces | null
}>()

const emit = defineEmits<{
	open: [photoId: string]
	/** A photo has no preview. */
	missing: []
	renameStop: [stopId: string, name: string | null]
	mergeStops: [stopId: string, intoId: string]
	decidePlace: [decision: StopPlaceDecision]
	saveAsPlace: [stopId: string]
}>()

/** Every stop of the trip in the order visited: the neighbours of a stop may be in another day. */
const stops = computed(() => props.days.flatMap((day) => day.stops))

function neighbour(stop: Stop, offset: -1 | 1): Stop | null {
	return stops.value[stops.value.indexOf(stop) + offset] ?? null
}

function heading(day: StopDay): string {
	const first = props.days[0]?.date
	if (day.date === null || first === null || first === undefined) {
		return t('tripbook', 'Undated')
	}
	return t('tripbook', 'Day {number} · {date}', { number: dayNumber(first, day.date), date: formatDay(day.date) })
}
</script>

<template>
	<div class="trip-days">
		<section v-for="day in props.days" :key="day.date ?? 'undated'" class="trip-days__day">
			<h3>{{ heading(day) }}</h3>
			<div v-if="day.stops.length > 0" class="trip-days__timeline">
				<template v-for="(stop, index) in day.stops" :key="stop.stop.id">
					<TripLeg v-if="index > 0" :from="day.stops[index - 1]!" :to="stop" />
					<TripStop
						:stop="stop"
						:previous="neighbour(stop, -1)"
						:next="neighbour(stop, 1)"
						:place="placeOfStop(stop.stop, props.places)"
						@open="emit('open', $event)"
						@missing="emit('missing')"
						@rename="emit('renameStop', stop.stop.id, $event)"
						@merge="(stopId, intoId) => emit('mergeStops', stopId, intoId)"
						@decidePlace="emit('decidePlace', $event)"
						@saveAsPlace="emit('saveAsPlace', stop.stop.id)" />
				</template>
			</div>
			<div v-if="day.loose.length > 0">
				<h4 v-if="day.stops.length > 0" class="trip-days__loose">
					{{ t('tripbook', 'Other photos') }}
				</h4>
				<TripPhotoGrid :photos="day.loose" @open="emit('open', $event)" @missing="emit('missing')" />
			</div>
		</section>
	</div>
</template>

<style scoped lang="scss">
.trip-days {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 8);

	&__day {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 5);
	}

	h3 {
		margin: 0;
		font-size: var(--default-font-size);
		font-weight: bold;
	}

	&__loose {
		margin: 0 0 calc(var(--default-grid-baseline) * 2);
		color: var(--color-text-maxcontrast);
		font-size: var(--default-font-size);
		font-weight: normal;
	}
}
</style>
