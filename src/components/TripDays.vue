<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripPlaces, TripRoute } from '../api/types.ts'
import type { StopPlaceDecision } from '../models/stopPlaces.ts'
import type { TripStop as Stop, StopDay } from '../models/tripStops.ts'

import { computed, nextTick, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import OpenIcon from 'vue-material-design-icons/ChevronDown.vue'
import FoldedIcon from 'vue-material-design-icons/ChevronRight.vue'
import AddStopIcon from 'vue-material-design-icons/MapMarkerPlusOutline.vue'
import MarkdownNote from './MarkdownNote.vue'
import TripLeg from './TripLeg.vue'
import TripPhotoGrid from './TripPhotoGrid.vue'
import TripStop from './TripStop.vue'
import { n, t } from '../l10n.ts'
import { placeOfStop } from '../models/stopPlaces.ts'
import { previousStopOfDay, routeLegBetween } from '../models/tripStops.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { dayAnchor, dayHeading, dayKey, stopAnchor } from '../utils/stopLabels.ts'

const props = defineProps<{
	days: StopDay[]
	/** The places the stops were at or probably were at; null while they are not known. */
	places: TripPlaces | null
	/** Road route of the shown trip/day, used to show driving time and distance between planned stops. */
	route?: TripRoute | null
	/** Full trip stops (even when filtered to one day) so inter-day arrival transfers are known. */
	allStops?: Stop[]
	/** Full trip route so inter-day transfer distances use the routed leg. */
	fullRoute?: TripRoute | null
	/** Date of the trip's first day, so filtering to a later day keeps its real day number. */
	firstDate?: string | null
	/** Markdown notes per day, keyed by YYYY-MM-DD. */
	dayNotes?: Record<string, string> | null
	/** Temporarily expands all folded days while printing / exporting to PDF. */
	printAll?: boolean
}>()

const emit = defineEmits<{
	open: [photoId: string]
	focusStop: [stopId: string]
	/** A photo has no preview. */
	missing: []
	uploadStopPhotos: [stopId: string]
	addStopFiles: [stopId: string]
	addStop: [date: string | null]
	editStop: [stop: Stop]
	reorderDay: [stopIds: string[]]
	renameStop: [stopId: string, name: string | null]
	saveStopNote: [stopId: string, note: string | null]
	saveDayNote: [date: string, note: string | null]
	mergeStops: [stopId: string, intoId: string]
	deleteStop: [stopId: string]
	decidePlace: [decision: StopPlaceDecision]
	saveAsPlace: [stopId: string]
}>()

/** Keys of days folded by the user; cleared when the component remounts for another trip. */
const folded = ref<Set<string>>(new Set())

/** Every stop shown in the order visited: the neighbours of a stop may be in another day. */
const stops = computed(() => props.days.flatMap((day) => day.stops))
const tripStops = computed(() => props.allStops ?? stops.value)
const originDate = computed(() => props.firstDate === undefined ? (props.days[0]?.date ?? null) : props.firstDate)

function transferOrigin(day: StopDay): Stop | null {
	return previousStopOfDay(tripStops.value, day)
}

function isFolded(day: StopDay): boolean {
	return !props.printAll && folded.value.has(dayKey(day.date))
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

function unfold(key: string): void {
	if (folded.value.has(key)) {
		const next = new Set(folded.value)
		next.delete(key)
		folded.value = next
	}
}

function photoCount(day: StopDay): number {
	return day.loose.length + day.stops.reduce((total, stop) => total + stop.photos.length, 0)
}

function foldedSummary(day: StopDay): string {
	const photos = photoCount(day)
	if (photos > 0) {
		return n('tripbook', '%n photo', '%n photos', photos)
	}
	return n('tripbook', '%n stop', '%n stops', day.stops.length)
}

/** Unfolds the stop's day if folded and scrolls the stop into view (from the map). */
async function revealStop(stopId: string): Promise<void> {
	const owner = props.days.find((day) => day.stops.some((stop) => stop.stop.id === stopId))
	if (owner !== undefined) {
		unfold(dayKey(owner.date))
		await nextTick()
	}
	document.getElementById(stopAnchor(stopId))?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

function neighbour(stop: Stop, offset: -1 | 1): Stop | null {
	return stops.value[stops.value.indexOf(stop) + offset] ?? null
}

function moveStopInDay(day: StopDay, index: number, offset: -1 | 1): void {
	const target = index + offset
	if (target < 0 || target >= day.stops.length) {
		return
	}
	const ids = day.stops.map((item) => item.stop.id)
	;[ids[index], ids[target]] = [ids[target]!, ids[index]!]
	emit('reorderDay', ids)
}

defineExpose({ revealStop, unfold })
</script>

<template>
	<div class="trip-days">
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
						{{ dayHeading(originDate, day) }}
					</button>
				</h3>
				<span v-if="isFolded(day)" class="trip-days__summary">
					{{ foldedSummary(day) }}
				</span>
				<NcButton
					v-if="!isFolded(day)"
					class="trip-days__add-stop"
					variant="tertiary"
					@click="emit('addStop', day.date)">
					<template #icon>
						<AddStopIcon :size="ICON_SIZE" />
					</template>
					{{ t('tripbook', 'Add stop') }}
				</NcButton>
			</header>
			<template v-if="!isFolded(day)">
				<MarkdownNote
					v-if="day.date !== null"
					:value="props.dayNotes?.[day.date] ?? null"
					:label="t('tripbook', 'Day notes')"
					:addLabel="t('tripbook', 'Add day notes')"
					@save="emit('saveDayNote', day.date, $event)" />
				<div v-if="day.stops.length > 0" class="trip-days__timeline">
					<TripLeg
						v-if="transferOrigin(day) !== null"
						:from="transferOrigin(day)!"
						:to="day.stops[0]!"
						:routeLeg="routeLegBetween(props.fullRoute ?? props.route, transferOrigin(day)!.stop.id, day.stops[0]!.stop.id)"
						transfer />
					<template v-for="(stop, index) in day.stops" :key="stop.stop.id">
						<TripLeg
							v-if="index > 0"
							:from="day.stops[index - 1]!"
							:to="stop"
							:routeLeg="routeLegBetween(props.route, day.stops[index - 1]!.stop.id, stop.stop.id)" />
						<TripStop
							:stop="stop"
							:previous="neighbour(stop, -1)"
							:next="neighbour(stop, 1)"
							:place="placeOfStop(stop.stop, props.places)"
							:canMoveUp="index > 0"
							:canMoveDown="index < day.stops.length - 1"
							:printing="props.printAll"
							@open="emit('open', $event)"
							@focusStop="emit('focusStop', stop.stop.id)"
							@missing="emit('missing')"
							@uploadPhotos="emit('uploadStopPhotos', stop.stop.id)"
							@addFiles="emit('addStopFiles', stop.stop.id)"
							@editDetails="emit('editStop', stop)"
							@moveUp="moveStopInDay(day, index, -1)"
							@moveDown="moveStopInDay(day, index, 1)"
							@rename="emit('renameStop', stop.stop.id, $event)"
							@saveNote="emit('saveStopNote', stop.stop.id, $event)"
							@merge="(stopId, intoId) => emit('mergeStops', stopId, intoId)"
							@delete="emit('deleteStop', stop.stop.id)"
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

	&__add-stop {
		margin-inline-start: auto;
	}

	&__loose {
		margin: 0 0 calc(var(--default-grid-baseline) * 2);
		color: var(--color-text-maxcontrast);
		font-size: var(--default-font-size);
		font-weight: normal;
	}
}
</style>
