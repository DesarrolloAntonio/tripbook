<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripPlaces } from '../api/types.ts'
import type { StopPlaceDecision } from '../models/stopPlaces.ts'
import type { TripStop as Stop, StopDay } from '../models/tripStops.ts'

import { computed, nextTick, ref } from 'vue'
import OpenIcon from 'vue-material-design-icons/ChevronDown.vue'
import FoldedIcon from 'vue-material-design-icons/ChevronRight.vue'
import TripDayBar from './TripDayBar.vue'
import TripLeg from './TripLeg.vue'
import TripPhotoGrid from './TripPhotoGrid.vue'
import TripStop from './TripStop.vue'
import { n, t } from '../l10n.ts'
import { placeOfStop } from '../models/stopPlaces.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { dayAnchor, dayHeading, stopAnchor } from '../utils/stopLabels.ts'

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

/** Keys of days folded by the user; cleared when the component remounts for another trip. */
const folded = ref<Set<string>>(new Set())

/** Every stop of the trip in the order visited: the neighbours of a stop may be in another day. */
const stops = computed(() => props.days.flatMap((day) => day.stops))

function dayKey(date: string | null): string {
	return date ?? 'undated'
}

function isFolded(day: StopDay): boolean {
	return folded.value.has(dayKey(day.date))
}

function toggleDay(day: StopDay): void {
	const next = new Set(folded.value)
	const key = dayKey(day.date)
	if (next.has(key)) {
		next.delete(key)
	} else {
		next.add(key)
	}
	folded.value = next
}

function unfold(date: string | null): void {
	const key = dayKey(date)
	if (folded.value.has(key)) {
		const next = new Set(folded.value)
		next.delete(key)
		folded.value = next
	}
}

function photoCount(day: StopDay): number {
	return day.loose.length + day.stops.reduce((total, stop) => total + stop.photos.length, 0)
}

async function jumpToDay(date: string | null): Promise<void> {
	unfold(date)
	await nextTick()
	document.getElementById(dayAnchor(date))?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

/** Unfolds the stop's day if folded and scrolls the stop into view (from the map). */
async function revealStop(stopId: string): Promise<void> {
	const owner = props.days.find((day) => day.stops.some((stop) => stop.stop.id === stopId))
	if (owner !== undefined) {
		unfold(owner.date)
		await nextTick()
	}
	document.getElementById(stopAnchor(stopId))?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

function neighbour(stop: Stop, offset: -1 | 1): Stop | null {
	return stops.value[stops.value.indexOf(stop) + offset] ?? null
}

defineExpose({ revealStop })
</script>

<template>
	<div class="trip-days">
		<TripDayBar v-if="props.days.length > 1" :days="props.days" @select="jumpToDay" />
		<section
			v-for="day in props.days"
			:id="dayAnchor(day.date)"
			:key="dayKey(day.date)"
			class="trip-days__day">
			<header class="trip-days__header">
				<h3>
					<button
						type="button"
						class="trip-days__toggle"
						:aria-expanded="!isFolded(day)"
						@click="toggleDay(day)">
						<FoldedIcon
							v-if="isFolded(day)"
							:size="ICON_SIZE"
							title=""
							aria-hidden="true" />
						<OpenIcon
							v-else
							:size="ICON_SIZE"
							title=""
							aria-hidden="true" />
						{{ dayHeading(props.days, day) }}
					</button>
				</h3>
				<span v-if="isFolded(day)" class="trip-days__summary">
					{{ n('tripbook', '%n photo', '%n photos', photoCount(day)) }}
				</span>
			</header>
			<template v-if="!isFolded(day)">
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
			</template>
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
		// Clears the sticky day bar when jumping to a day.
		scroll-margin-top: calc(var(--default-grid-baseline) * 14);
	}

	&__header {
		display: flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	h3 {
		margin: 0;
		font-size: var(--default-font-size);
		font-weight: bold;
	}

	&__toggle {
		display: inline-flex;
		align-items: center;
		gap: var(--default-grid-baseline);
		padding: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 2) var(--default-grid-baseline) 0;
		margin: 0;
		border: none;
		border-radius: var(--border-radius);
		background: transparent;
		color: inherit;
		font: inherit;
		cursor: pointer;

		&:hover {
			background: var(--color-background-hover);
		}

		&:focus-visible {
			outline: 2px solid var(--color-main-text);
			outline-offset: 2px;
		}
	}

	&__summary {
		color: var(--color-text-maxcontrast);
	}

	&__loose {
		margin: 0 0 calc(var(--default-grid-baseline) * 2);
		color: var(--color-text-maxcontrast);
		font-size: var(--default-font-size);
		font-weight: normal;
	}
}
</style>
