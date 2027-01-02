<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Stop, Trip, TripPhoto } from '../api/types.ts'

import { computed, ref, watch } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionLink from '@nextcloud/vue/components/NcActionLink'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import CalendarExportIcon from 'vue-material-design-icons/CalendarExportOutline.vue'
import CalendarIcon from 'vue-material-design-icons/CalendarRangeOutline.vue'
import CameraIcon from 'vue-material-design-icons/CameraOutline.vue'
import ExportIcon from 'vue-material-design-icons/DownloadOutline.vue'
import HiddenIcon from 'vue-material-design-icons/EyeOffOutline.vue'
import DossierIcon from 'vue-material-design-icons/FileDocumentOutline.vue'
import AddPhotosIcon from 'vue-material-design-icons/ImagePlusOutline.vue'
import AlbumSyncIcon from 'vue-material-design-icons/LinkVariant.vue'
import AddStopIcon from 'vue-material-design-icons/MapMarkerPlusOutline.vue'
import PrintIcon from 'vue-material-design-icons/PrinterOutline.vue'
import RefreshIcon from 'vue-material-design-icons/Refresh.vue'
import ShareIcon from 'vue-material-design-icons/ShareVariantOutline.vue'
import SyncIcon from 'vue-material-design-icons/Sync.vue'
import DeleteIcon from 'vue-material-design-icons/TrashCanOutline.vue'
import ImportGpxIcon from 'vue-material-design-icons/UploadOutline.vue'
import InlineEditableText from './InlineEditableText.vue'
import { tripGpxUrl, tripIcsUrl, tripPhotoPreviewUrl } from '../api/trips.ts'
import { t } from '../l10n.ts'
import { groupByDay, tripRange } from '../models/trip.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { formatTripRange } from '../utils/formatTripDates.ts'

const props = defineProps<{
	trip: Trip
	photos: TripPhoto[]
	stops?: Stop[]
	importing?: boolean
	importingGpx?: boolean
	refreshing?: boolean
}>()

const emit = defineEmits<{
	rename: [name: string]
	delete: []
	share: []
	changeCover: []
	editDates: []
	addStop: []
	addPhotos: []
	addNewPhotos: []
	albumSync: []
	uploadPhotos: []
	importGpx: []
	refreshMetadata: []
	openHidden: []
	exportDossier: []
	print: []
}>()

/** Wide enough for the banner on a large screen. */
const COVER_WIDTH = 1600
const COVER_HEIGHT = 600

const confirmingDelete = ref(false)
/** The cover photo has no preview (file gone, or a format the server makes none of). */
const coverMissing = ref(false)
const changeCoverBtn = ref<HTMLButtonElement | null>(null)

const range = computed(() => formatTripRange(tripRange(props.trip, props.photos, props.stops)))
const hiddenCount = computed(() => props.photos.filter((photo) => photo.hidden).length)
const hasVisiblePhotos = computed(() => props.photos.some((photo) => !photo.hidden))

/** The chosen cover while it is visible, else the first photo of the trip. */
const coverId = computed(() => {
	const visible = props.photos.filter((photo) => !photo.hidden)
	if (visible.some((photo) => photo.id === props.trip.coverPhotoId)) {
		return props.trip.coverPhotoId
	}
	return groupByDay(props.photos)[0]?.photos[0]?.id ?? null
})

watch(coverId, () => {
	coverMissing.value = false
})

const deleteButtons = computed(() => [
	{ label: t('tripbook', 'Cancel') },
	{ label: t('tripbook', 'Delete trip'), variant: 'error' as const, callback: () => emit('delete') },
])

function rename(name: string): void {
	const trimmed = name.trim()
	if (trimmed !== '' && trimmed !== props.trip.name) {
		emit('rename', trimmed)
	}
}

function focusChangeCover(): void {
	changeCoverBtn.value?.focus()
}

defineExpose({ focusChangeCover })
</script>

<template>
	<!-- Keyed: an edit begun on one trip is not carried over to the next one shown. -->
	<header :key="props.trip.id" class="trip-header">
		<div v-if="hasVisiblePhotos" class="trip-header__cover-wrap" :class="{ 'trip-header__cover-wrap--missing': !coverId || coverMissing }">
			<img
				v-if="coverId && !coverMissing"
				class="trip-header__cover"
				:src="tripPhotoPreviewUrl(coverId, COVER_WIDTH, COVER_HEIGHT)"
				alt=""
				@error="coverMissing = true">
			<button
				ref="changeCoverBtn"
				type="button"
				class="trip-header__change-cover"
				:class="{ 'trip-header__change-cover--standalone': !coverId || coverMissing }"
				@click="emit('changeCover')">
				<CameraIcon :size="18" aria-hidden="true" />
				<span>{{ t('tripbook', 'Change cover') }}</span>
			</button>
		</div>
		<div class="trip-header__title">
			<div class="trip-header__text">
				<InlineEditableText :value="props.trip.name" :label="t('tripbook', 'Name')" @save="rename">
					<h2>{{ props.trip.name }}</h2>
				</InlineEditableText>
				<p v-if="range" class="trip-header__range">
					{{ range }}
				</p>
			</div>
			<div class="trip-header__actions">
				<NcButton
					v-if="props.trip.source"
					variant="tertiary"
					:disabled="props.importing"
					:aria-label="t('tripbook', 'Sync album')"
					@click="emit('addNewPhotos')">
					<template #icon>
						<SyncIcon :size="ICON_SIZE" />
					</template>
					{{ t('tripbook', 'Sync album') }}
				</NcButton>
				<NcButton variant="tertiary" :aria-label="t('tripbook', 'Share trip')" @click="emit('share')">
					<template #icon>
						<ShareIcon :size="ICON_SIZE" />
					</template>
					{{ t('tripbook', 'Share') }}
				</NcButton>
				<NcActions forceMenu :aria-label="t('tripbook', 'Trip actions')">
					<NcActionButton closeAfterClick @click="emit('addStop')">
						<template #icon>
							<AddStopIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Add stop') }}
					</NcActionButton>
					<NcActionButton closeAfterClick @click="emit('editDates')">
						<template #icon>
							<CalendarIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Edit dates') }}
					</NcActionButton>
					<NcActionButton
						:disabled="props.importing"
						closeAfterClick
						@click="emit('albumSync')">
						<template #icon>
							<AlbumSyncIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Album & sync') }}
					</NcActionButton>
					<NcActionButton
						v-if="props.trip.source"
						:disabled="props.importing"
						closeAfterClick
						@click="emit('addNewPhotos')">
						<template #icon>
							<SyncIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Add new photos') }}
					</NcActionButton>
					<NcActionButton
						:disabled="props.importing"
						closeAfterClick
						@click="emit('addPhotos')">
						<template #icon>
							<AddPhotosIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Add photos') }}
					</NcActionButton>
					<NcActionButton
						:disabled="props.importing"
						closeAfterClick
						@click="emit('uploadPhotos')">
						<template #icon>
							<ImportGpxIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Upload photos') }}
					</NcActionButton>
					<NcActionButton
						v-if="props.photos.length > 0"
						:disabled="props.refreshing"
						closeAfterClick
						@click="emit('refreshMetadata')">
						<template #icon>
							<RefreshIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Refresh photo metadata') }}
					</NcActionButton>
					<NcActionButton
						v-if="hiddenCount > 0"
						closeAfterClick
						@click="emit('openHidden')">
						<template #icon>
							<HiddenIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Hidden photos ({count})', { count: hiddenCount }) }}
					</NcActionButton>
					<NcActionButton
						:disabled="props.importingGpx"
						closeAfterClick
						@click="emit('importGpx')">
						<template #icon>
							<ImportGpxIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Import GPX') }}
					</NcActionButton>
					<NcActionLink
						:href="tripGpxUrl(props.trip.id)"
						download
						closeAfterClick>
						<template #icon>
							<ExportIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Export GPX') }}
					</NcActionLink>
					<NcActionLink
						:href="tripIcsUrl(props.trip.id)"
						download
						closeAfterClick>
						<template #icon>
							<CalendarExportIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Export calendar (.ics)') }}
					</NcActionLink>
					<NcActionButton closeAfterClick @click="emit('exportDossier')">
						<template #icon>
							<DossierIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Export dossier (PDF / HTML)…') }}
					</NcActionButton>
					<NcActionButton closeAfterClick @click="emit('print')">
						<template #icon>
							<PrintIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Print') }}
					</NcActionButton>
					<NcActionButton closeAfterClick @click="confirmingDelete = true">
						<template #icon>
							<DeleteIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Delete') }}
					</NcActionButton>
				</NcActions>
			</div>
		</div>
		<NcDialog
			v-model:open="confirmingDelete"
			:name="t('tripbook', 'Delete the trip?')"
			:message="t('tripbook', 'Your photos stay in Files.')"
			:buttons="deleteButtons" />
	</header>
</template>

<style scoped lang="scss">
.trip-header {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);

	&__cover-wrap {
		position: relative;

		&--missing {
			display: flex;
			justify-content: flex-end;
		}
	}

	&__cover {
		display: block;
		width: 100%;
		height: clamp(160px, 30vh, 320px);
		object-fit: cover;
		border-radius: var(--border-radius-container);
	}

	button.trip-header__change-cover {
		position: absolute;
		bottom: calc(var(--default-grid-baseline) * 3);
		inset-inline-end: calc(var(--default-grid-baseline) * 3);
		display: inline-flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 1.5);
		min-height: 36px;
		margin: 0;
		padding: 0 calc(var(--default-grid-baseline) * 3);
		border: 1px solid var(--color-border-dark);
		border-radius: var(--border-radius-pill);
		background-color: var(--color-main-background);
		color: var(--color-main-text);
		box-shadow: 0 2px 6px var(--color-box-shadow);
		font: inherit;
		font-size: var(--font-size-small);
		font-weight: 600;
		cursor: pointer;
		opacity: 1;
		transition: opacity 0.15s ease, background-color 0.15s ease;

		&:hover {
			background-color: var(--color-background-hover);
		}

		&:focus-visible {
			opacity: 1;
			outline: 2px solid var(--color-primary-element);
			outline-offset: 2px;
		}

		@media (prefers-reduced-motion: reduce) {
			transition: none;
		}
	}

	button.trip-header__change-cover--standalone {
		position: static;
		opacity: 1;
		box-shadow: none;
	}

	@media (hover: hover) and (min-width: 769px) {
		button.trip-header__change-cover:not(.trip-header__change-cover--standalone) {
			opacity: 0;
		}

		&__cover-wrap:hover button.trip-header__change-cover,
		&__cover-wrap:focus-within button.trip-header__change-cover {
			opacity: 1;
		}
	}

	&__title {
		display: flex;
		flex-wrap: wrap;
		align-items: flex-start;
		justify-content: space-between;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__actions {
		display: flex;
		align-items: center;
		gap: var(--default-grid-baseline);
		flex-shrink: 0;
	}

	// Takes the row, so that the name field and its buttons have room while editing.
	&__text {
		flex: 1 1 min(220px, 100%);
		min-width: 0;
	}

	h2 {
		margin: 0;
	}

	&__range {
		color: var(--color-text-maxcontrast);
	}
}
</style>
