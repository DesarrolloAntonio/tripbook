<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { StopPlaceDecision, StopPlaceLink } from '../models/stopPlaces.ts'
import type { TripStop } from '../models/tripStops.ts'

import { computed, ref } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import MoveDownIcon from 'vue-material-design-icons/ArrowDown.vue'
import MoveUpIcon from 'vue-material-design-icons/ArrowUp.vue'
import MergeIcon from 'vue-material-design-icons/CallMerge.vue'
import AddPhotosIcon from 'vue-material-design-icons/ImagePlusOutline.vue'
import UnlinkIcon from 'vue-material-design-icons/MapMarkerOffOutline.vue'
import LocationIcon from 'vue-material-design-icons/MapMarkerOutline.vue'
import SaveAsPlaceIcon from 'vue-material-design-icons/MapMarkerPlusOutline.vue'
import SuggestIcon from 'vue-material-design-icons/MapMarkerQuestionOutline.vue'
import NoteIcon from 'vue-material-design-icons/PencilOutline.vue'
import DeleteIcon from 'vue-material-design-icons/TrashCanOutline.vue'
import UploadIcon from 'vue-material-design-icons/UploadOutline.vue'
import InlineEditableText from './InlineEditableText.vue'
import MarkdownNote from './MarkdownNote.vue'
import StopPlace from './StopPlace.vue'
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
	/** The place it was at, or probably was at; null when there is none to show. */
	place: StopPlaceLink | null
	/** Whether the stop can move earlier or later within its day. */
	canMoveUp?: boolean
	canMoveDown?: boolean
	/** Hides interactive upload buttons while printing. */
	printing?: boolean
}>()

const emit = defineEmits<{
	open: [photoId: string]
	/** Centers the trip map on this stop. */
	focusStop: []
	/** A photo has no preview. */
	missing: []
	/** Uploads photos directly from the user's device into this stop. */
	uploadPhotos: []
	/** Picks existing photos from Nextcloud Files into this stop. */
	addFiles: []
	/** Null gives the name back to the server to find. */
	rename: [name: string | null]
	/** Saves the Markdown note of the stop; null clears it. */
	saveNote: [note: string | null]
	/** Opens the editor for the stop's date and location. */
	editDetails: []
	moveUp: []
	moveDown: []
	/** The photos of `stopId` go to `intoId`: the earlier stop of the two stays. */
	merge: [stopId: string, intoId: string]
	decidePlace: [decision: StopPlaceDecision]
	/** The stop becomes a new place of the user. */
	saveAsPlace: []
	/** Removes the stop; its photos stay in the trip. */
	delete: []
}>()

const noteEditor = ref<InstanceType<typeof MarkdownNote> | null>(null)
const confirmingDelete = ref(false)

const deleteButtons = computed(() => [
	{ label: t('tripbook', 'Cancel') },
	{ label: t('tripbook', 'Delete stop'), variant: 'error' as const, callback: () => emit('delete') },
])

const heading = computed(() => {
	if (props.stop.stop.name !== null) {
		return props.stop.stop.name
	}
	if (props.place?.kind === 'confirmed') {
		return props.place.place.name
	}
	return stopTitle(props.stop)
})

/** "10:05 AM – 11:30 AM · 12 photos"; without the times when no photo has one, null without photos. */
const details = computed(() => {
	if (props.stop.photos.length === 0) {
		return null
	}
	const count = n('tripbook', '%n photo', '%n photos', props.stop.photos.length)
	const dated = props.stop.photos.map((photo) => photo.takenAt).filter((takenAt) => takenAt !== null)
	return dated.length === 0 ? count : `${formatTimeRange(dated.at(0)!, dated.at(-1)!)} · ${count}`
})

/** A decision can be taken back: the stop is then free for a suggestion again. */
const decided = computed(() => props.stop.stop.match)

function decide(kind: 'confirm' | 'reject'): void {
	if (props.place !== null) {
		emit('decidePlace', { kind, stop: props.stop.stop, placeId: props.place.place.id })
	}
}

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
			<button
				v-if="props.stop.position"
				type="button"
				class="trip-stop__number trip-stop__number--focusable"
				:title="t('tripbook', 'Show on map')"
				:aria-label="t('tripbook', 'Show stop {number} on map', { number: props.stop.number })"
				@click="emit('focusStop')">
				{{ props.stop.number }}
			</button>
			<span v-else class="trip-stop__number" aria-hidden="true">{{ props.stop.number }}</span>
			<div class="trip-stop__text">
				<InlineEditableText :value="props.stop.stop.name ?? ''" :label="t('tripbook', 'Name of the stop')" @save="rename">
					<h4>{{ heading }}</h4>
				</InlineEditableText>
				<p v-if="details" class="trip-stop__details">
					{{ details }}
				</p>
				<StopPlace
					v-if="props.place"
					:link="props.place"
					@confirm="decide('confirm')"
					@reject="decide('reject')" />
			</div>
			<NcActions forceMenu :aria-label="t('tripbook', 'Stop actions')">
				<NcActionButton closeAfterClick @click="emit('uploadPhotos')">
					<template #icon>
						<UploadIcon :size="ICON_SIZE" />
					</template>
					{{ t('tripbook', 'Upload photos') }}
				</NcActionButton>
				<NcActionButton closeAfterClick @click="emit('addFiles')">
					<template #icon>
						<AddPhotosIcon :size="ICON_SIZE" />
					</template>
					{{ t('tripbook', 'Add photos from Files') }}
				</NcActionButton>
				<NcActionButton closeAfterClick @click="noteEditor?.edit()">
					<template #icon>
						<NoteIcon :size="ICON_SIZE" />
					</template>
					{{ props.stop.stop.note ? t('tripbook', 'Edit note') : t('tripbook', 'Add note') }}
				</NcActionButton>
				<NcActionButton closeAfterClick @click="emit('editDetails')">
					<template #icon>
						<LocationIcon :size="ICON_SIZE" />
					</template>
					{{ t('tripbook', 'Edit date and location') }}
				</NcActionButton>
				<NcActionButton v-if="props.canMoveUp" closeAfterClick @click="emit('moveUp')">
					<template #icon>
						<MoveUpIcon :size="ICON_SIZE" />
					</template>
					{{ t('tripbook', 'Move earlier') }}
				</NcActionButton>
				<NcActionButton v-if="props.canMoveDown" closeAfterClick @click="emit('moveDown')">
					<template #icon>
						<MoveDownIcon :size="ICON_SIZE" />
					</template>
					{{ t('tripbook', 'Move later') }}
				</NcActionButton>
				<NcActionButton v-if="decided !== 'confirmed'" closeAfterClick @click="emit('saveAsPlace')">
					<template #icon>
						<SaveAsPlaceIcon :size="ICON_SIZE" />
					</template>
					{{ t('tripbook', 'Save as place') }}
				</NcActionButton>
				<NcActionButton v-if="decided" closeAfterClick @click="emit('decidePlace', { kind: 'undecide', stop: props.stop.stop })">
					<template #icon>
						<UnlinkIcon v-if="decided === 'confirmed'" :size="ICON_SIZE" />
						<SuggestIcon v-else :size="ICON_SIZE" />
					</template>
					{{ decided === 'confirmed' ? t('tripbook', 'Unlink from the place') : t('tripbook', 'Suggest a place again') }}
				</NcActionButton>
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
				<NcActionButton closeAfterClick @click="confirmingDelete = true">
					<template #icon>
						<DeleteIcon :size="ICON_SIZE" />
					</template>
					{{ t('tripbook', 'Delete stop') }}
				</NcActionButton>
			</NcActions>
		</header>
		<TripPhotoGrid
			v-if="props.stop.photos.length > 0"
			class="trip-stop__photos"
			:photos="props.stop.photos"
			@open="emit('open', $event)"
			@missing="emit('missing')" />
		<div v-else-if="!props.printing" class="trip-stop__photo-actions">
			<NcButton size="small" variant="tertiary" @click="emit('uploadPhotos')">
				<template #icon>
					<UploadIcon :size="18" />
				</template>
				{{ t('tripbook', 'Upload photos') }}
			</NcButton>
			<NcButton size="small" variant="tertiary" @click="emit('addFiles')">
				<template #icon>
					<AddPhotosIcon :size="18" />
				</template>
				{{ t('tripbook', 'From Files') }}
			</NcButton>
		</div>
		<div class="trip-stop__note">
			<MarkdownNote
				ref="noteEditor"
				:value="props.stop.stop.note"
				:label="t('tripbook', 'Stop note')"
				@save="emit('saveNote', $event)" />
		</div>
		<NcDialog
			v-model:open="confirmingDelete"
			:name="t('tripbook', 'Delete this stop?')"
			:message="t('tripbook', 'Your photos stay in the trip.')"
			:buttons="deleteButtons" />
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
		padding: 0;
		// Level with the name, whose row is as tall as its edit button.
		margin-top: calc((var(--default-clickable-area) - var(--size)) / 2);
		border: none;
		border-radius: var(--border-radius-pill);
		background: var(--color-primary-element);
		color: var(--color-primary-element-text);
		font: inherit;
		font-weight: bold;
		line-height: var(--size);
		text-align: center;

		&--focusable {
			cursor: pointer;
			transition: transform 0.15s ease, box-shadow 0.15s ease;

			&:hover {
				transform: scale(1.1);
				box-shadow: 0 2px 6px var(--color-box-shadow);
			}

			&:focus-visible {
				outline: 2px solid var(--color-main-text);
				outline-offset: 2px;
			}
		}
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

	&__photos,
	&__photo-actions,
	&__note {
		padding-inline-start: calc(timeline.$marker + timeline.$gap);
	}

	&__photo-actions {
		display: flex;
		flex-wrap: wrap;
		gap: var(--default-grid-baseline);
	}

	&__note:not(:empty) {
		margin-top: calc(var(--default-grid-baseline) * 2);
	}
}
</style>
