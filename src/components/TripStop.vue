<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripStop } from '../models/tripStops.ts'

import { computed } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import MergeIcon from 'vue-material-design-icons/CallMerge.vue'
import InlineEditableText from './InlineEditableText.vue'
import TripPhotoGrid from './TripPhotoGrid.vue'
import { n, t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { formatTimeRange } from '../utils/formatTripDates.ts'
import { stopAnchor, stopTitle } from '../utils/stopLabels.ts'

const props = defineProps<{
	stop: TripStop
	/** The stops visited just before and after; null at the ends of the trip. */
	previous: TripStop | null
	next: TripStop | null
}>()

const emit = defineEmits<{
	open: [photoId: string]
	/** A photo has no preview. */
	missing: []
	/** Null gives the name back to the server to find. */
	rename: [name: string | null]
	/** The photos of `stopId` go to `intoId`: the earlier stop of the two stays. */
	merge: [stopId: string, intoId: string]
}>()

/** "10:05 AM – 11:30 AM · 12 photos"; without the times when no photo has one. */
const details = computed(() => {
	const count = n('tripbook', '%n photo', '%n photos', props.stop.photos.length)
	const dated = props.stop.photos.map((photo) => photo.takenAt).filter((takenAt) => takenAt !== null)
	return dated.length === 0 ? count : `${formatTimeRange(dated.at(0)!, dated.at(-1)!)} · ${count}`
})

function rename(text: string): void {
	const name = text.trim() === '' ? null : text.trim()
	if (name !== props.stop.stop.name) {
		emit('rename', name)
	}
}
</script>

<template>
	<section :id="stopAnchor(props.stop.stop.id)" class="trip-stop">
		<header class="trip-stop__header">
			<span class="trip-stop__number" aria-hidden="true">{{ props.stop.number }}</span>
			<div class="trip-stop__text">
				<InlineEditableText :value="props.stop.stop.name ?? ''" :label="t('tripbook', 'Name of the stop')" @save="rename">
					<h4>{{ stopTitle(props.stop) }}</h4>
				</InlineEditableText>
				<p class="trip-stop__details">
					{{ details }}
				</p>
			</div>
			<NcActions v-if="props.previous || props.next" forceMenu :aria-label="t('tripbook', 'Stop actions')">
				<NcActionButton v-if="props.previous" closeAfterClick @click="emit('merge', props.stop.stop.id, props.previous.stop.id)">
					<template #icon>
						<MergeIcon :size="ICON_SIZE" />
					</template>
					{{ t('tripbook', 'Merge with the previous stop') }}
				</NcActionButton>
				<NcActionButton v-if="props.next" closeAfterClick @click="emit('merge', props.next.stop.id, props.stop.stop.id)">
					<template #icon>
						<MergeIcon :size="ICON_SIZE" />
					</template>
					{{ t('tripbook', 'Merge with the next stop') }}
				</NcActionButton>
			</NcActions>
		</header>
		<TripPhotoGrid
			class="trip-stop__photos"
			:photos="props.stop.photos"
			@open="emit('open', $event)"
			@missing="emit('missing')" />
	</section>
</template>

<style scoped lang="scss">
@use '../styles/timeline.scss';

.trip-stop {
	// The rail leaves from the middle of the number and runs down beside the photos.
	@include timeline.rail($from: calc(var(--default-clickable-area) / 2));
	// Leaves room above when the map scrolls to the stop.
	scroll-margin-top: calc(var(--default-grid-baseline) * 4);

	&__header {
		display: flex;
		align-items: flex-start;
		gap: timeline.$gap;
		margin-bottom: calc(var(--default-grid-baseline) * 2);
	}

	&__number {
		--size: #{timeline.$marker};
		// Over the rail.
		position: relative;
		flex-shrink: 0;
		min-width: var(--size);
		// Level with the name, whose row is as tall as its edit button.
		margin-top: calc((var(--default-clickable-area) - var(--size)) / 2);
		border-radius: var(--border-radius-pill);
		background: var(--color-primary-element);
		color: var(--color-primary-element-text);
		font-weight: bold;
		line-height: var(--size);
		text-align: center;
	}

	// Takes the row, so that the name field and its buttons have room while editing.
	&__text {
		flex: 1;
		min-width: 0;
	}

	// The name as it is shown (a form while it is edited) is level with its edit button.
	:deep(div.inline-editable-text) {
		align-items: center;
	}

	h4 {
		margin: 0;
		font-size: var(--default-font-size);
		font-weight: bold;
	}

	&__details {
		color: var(--color-text-maxcontrast);
	}

	&__photos {
		padding-inline-start: calc(timeline.$marker + timeline.$gap);
	}
}
</style>
