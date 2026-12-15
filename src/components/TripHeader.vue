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
import CalendarIcon from 'vue-material-design-icons/CalendarRangeOutline.vue'
import ExportIcon from 'vue-material-design-icons/DownloadOutline.vue'
import HiddenIcon from 'vue-material-design-icons/EyeOffOutline.vue'
import AddPhotosIcon from 'vue-material-design-icons/ImagePlusOutline.vue'
import AddStopIcon from 'vue-material-design-icons/MapMarkerPlusOutline.vue'
import PrintIcon from 'vue-material-design-icons/PrinterOutline.vue'
import RefreshIcon from 'vue-material-design-icons/Refresh.vue'
import ShareIcon from 'vue-material-design-icons/ShareVariantOutline.vue'
import DeleteIcon from 'vue-material-design-icons/TrashCanOutline.vue'
import ImportGpxIcon from 'vue-material-design-icons/UploadOutline.vue'
import InlineEditableText from './InlineEditableText.vue'
import { tripGpxUrl, tripPhotoPreviewUrl } from '../api/trips.ts'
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
	editDates: []
	addStop: []
	addPhotos: []
	addNewPhotos: []
	importGpx: []
	refreshMetadata: []
	openHidden: []
	print: []
}>()

/** Wide enough for the banner on a large screen. */
const COVER_WIDTH = 1600
const COVER_HEIGHT = 600

const confirmingDelete = ref(false)
/** The cover photo has no preview (file gone, or a format the server makes none of). */
const coverMissing = ref(false)

const range = computed(() => formatTripRange(tripRange(props.trip, props.photos, props.stops)))
const hiddenCount = computed(() => props.photos.filter((photo) => photo.hidden).length)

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
</script>

<template>
	<!-- Keyed: an edit begun on one trip is not carried over to the next one shown. -->
	<header :key="props.trip.id" class="trip-header">
		<img
			v-if="coverId && !coverMissing"
			class="trip-header__cover"
			:src="tripPhotoPreviewUrl(coverId, COVER_WIDTH, COVER_HEIGHT)"
			alt=""
			@error="coverMissing = true">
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
						v-if="props.trip.source"
						:disabled="props.importing"
						closeAfterClick
						@click="emit('addNewPhotos')">
						<template #icon>
							<AddPhotosIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Add new photos') }}
					</NcActionButton>
					<NcActionButton
						v-else
						:disabled="props.importing"
						closeAfterClick
						@click="emit('addPhotos')">
						<template #icon>
							<AddPhotosIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Add photos') }}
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

	&__cover {
		width: 100%;
		height: clamp(160px, 30vh, 320px);
		object-fit: cover;
		border-radius: var(--border-radius-container);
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
