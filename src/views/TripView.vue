<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { CreateStopFields, TripPhotoSource, UpdateStopFields } from '../api/types.ts'
import type { TripStop } from '../models/tripStops.ts'

import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import TripIcon from 'vue-material-design-icons/BagSuitcaseOutline.vue'
import AddStopDialog from '../components/AddStopDialog.vue'
import EditStopDialog from '../components/EditStopDialog.vue'
import HiddenPhotosDialog from '../components/HiddenPhotosDialog.vue'
import ImportPhotosDialog from '../components/ImportPhotosDialog.vue'
import MarkdownNote from '../components/MarkdownNote.vue'
import PhotoLightbox from '../components/PhotoLightbox.vue'
import TripDatesDialog from '../components/TripDatesDialog.vue'
import TripDayBar from '../components/TripDayBar.vue'
import TripDays from '../components/TripDays.vue'
import TripFigures from '../components/TripFigures.vue'
import TripHeader from '../components/TripHeader.vue'
import TripMap from '../components/TripMap.vue'
import TripPhotoMoves from '../components/TripPhotoMoves.vue'
import TripShareDialog from '../components/TripShareDialog.vue'
import { usePlaceNavigation } from '../composables/usePlaceNavigation.ts'
import { usePrintMode } from '../composables/usePrintMode.ts'
import { useStopEditing } from '../composables/useStopEditing.ts'
import { useTripActions } from '../composables/useTripActions.ts'
import { useTripStops } from '../composables/useTripStops.ts'
import { t } from '../l10n.ts'
import { logger } from '../logger.ts'
import { tripRange } from '../models/trip.ts'
import { hasRoutablePoints, photoMoves, photosAsShown, straightRoute } from '../models/tripStops.ts'
import { reportError } from '../reportError.ts'
import { RouteName } from '../routeNames.ts'
import { useSettingsStore } from '../stores/settings.ts'
import { useTripPlacesStore } from '../stores/tripPlaces.ts'
import { useTripsStore } from '../stores/trips.ts'
import { ALL_DAYS, dayKey } from '../utils/stopLabels.ts'

const route = useRoute()
const router = useRouter()
const trips = useTripsStore()
const { mapStyleUrl, heicPreviews } = useSettingsStore().config

const loading = ref(true)
const notFound = ref(false)
/** A photo of the trip has no preview. */
const previewMissing = ref(false)
/** The photo in the lightbox; null when closed. Kept by id, as moving a photo to another stop changes the order. */
const lightboxPhotoId = ref<string | null>(null)
/** When opened from a map cluster, limits the lightbox to the photos in that cluster. */
const lightboxClusterIds = ref<string[] | null>(null)
const selectedDay = ref(ALL_DAYS)
const showingHidden = ref(false)
const showAddStop = ref(false)
const addStopDate = ref<string | null>(null)
const showEditDates = ref(false)
const showImportPhotos = ref(false)
const showShare = ref(false)
const editingStop = ref<TripStop | null>(null)
const showEditStop = ref(false)
const savingStop = ref(false)
const tripDays = ref<InstanceType<typeof TripDays> | null>(null)
const tripMap = ref<InstanceType<typeof TripMap> | null>(null)
const gpxInput = ref<HTMLInputElement | null>(null)

const trip = computed(() => trips.current?.id === route.params.tripId ? trips.current : null)
const { stops, days, browsed, route: tripRoute, figures } = useTripStops(trip)
const { renameStop, saveStopNote, updateStop, reorderStops, deleteStop, mergeStops, splitStop, movePhoto, decidePlace } = useStopEditing()
const { importing, importingGpx, refreshing, addingStop, savingDates, setCover, hidePhoto, restorePhoto, addNewPhotos, importPhotos, refreshPhotoMetadata, importGpxFile, saveDates, saveNotes, saveDayNote, addStop } = useTripActions()
const tripPlaces = useTripPlacesStore()
const { createPlaceFromStop } = usePlaceNavigation()
const { printing, printTrip } = usePrintMode(() => tripMap.value?.prepareForPrint?.())

const hiddenPhotos = computed(() => trip.value?.photos.filter((photo) => photo.hidden) ?? [])

/** Falls back to all days if the chosen day disappeared after an edit. */
const activeDay = computed(() => days.value.some((day) => dayKey(day.date) === selectedDay.value) ? selectedDay.value : ALL_DAYS)
const firstDate = computed(() => days.value[0]?.date ?? null)
const shownDays = computed(() => activeDay.value === ALL_DAYS ? days.value : days.value.filter((day) => dayKey(day.date) === activeDay.value))
const shownStops = computed(() => shownDays.value.flatMap((day) => day.stops))
const shownBrowsed = computed(() => activeDay.value === ALL_DAYS ? browsed.value : photosAsShown(shownDays.value))
const shownMapPhotos = computed(() => activeDay.value === ALL_DAYS ? (trip.value?.photos ?? []) : shownBrowsed.value)
const shownRoute = computed(() => activeDay.value === ALL_DAYS ? tripRoute.value : (trips.dayRoutes[activeDay.value] ?? straightRoute(shownStops.value)))

watch([activeDay, shownStops], ([day, dayStops]) => {
	if (day !== ALL_DAYS && hasRoutablePoints(dayStops)) {
		void trips.loadDayRoute(day)
	}
})

const lightboxPhotos = computed(() => {
	if (lightboxClusterIds.value === null) {
		return shownBrowsed.value
	}
	const ids = new Set(lightboxClusterIds.value)
	return shownBrowsed.value.filter((photo) => ids.has(photo.id))
})

/** Position in `lightboxPhotos` of the photo in the lightbox. */
const lightboxIndex = computed({
	get: () => {
		const index = lightboxPhotos.value.findIndex((photo) => photo.id === lightboxPhotoId.value)
		return index === -1 ? null : index
	},
	set: (index) => {
		if (index === null) {
			lightboxPhotoId.value = null
			lightboxClusterIds.value = null
			return
		}
		lightboxPhotoId.value = lightboxPhotos.value[index]?.id ?? null
	},
})

watch(() => route.params.tripId, async (tripId) => {
	if (typeof tripId !== 'string') {
		return
	}
	loading.value = true
	notFound.value = false
	previewMissing.value = false
	lightboxPhotoId.value = null
	lightboxClusterIds.value = null
	selectedDay.value = ALL_DAYS
	try {
		await trips.open(tripId)
	} catch (error) {
		// A deleted trip or a stale link; anything else is logged.
		logger.info('Could not open the trip', { error })
		notFound.value = true
	} finally {
		loading.value = false
	}
}, { immediate: true })

function openPhoto(photoId: string): void {
	lightboxClusterIds.value = null
	lightboxPhotoId.value = photoId
}

function openCluster(photoIds: string[]): void {
	const ids = new Set(photoIds)
	const ordered = shownBrowsed.value.filter((photo) => ids.has(photo.id))
	if (ordered.length === 0) {
		return
	}
	lightboxClusterIds.value = ordered.map((photo) => photo.id)
	lightboxPhotoId.value = ordered[0]!.id
}

function scrollToStop(stopId: string): void {
	void tripDays.value?.revealStop(stopId)
}

function focusStopOnMap(stopId: string): void {
	tripMap.value?.focusStop?.(stopId)
}

function focusPointOnMap(lat: number, lon: number): void {
	tripMap.value?.focusPoint?.(lat, lon)
}

function selectDay(key: string): void {
	selectedDay.value = key
	if (key !== ALL_DAYS) {
		tripDays.value?.unfold(key)
	}
}

async function hideShownPhoto(photoId: string): Promise<void> {
	const index = lightboxPhotos.value.findIndex((photo) => photo.id === photoId)
	const nextId = lightboxPhotos.value[index + 1]?.id ?? lightboxPhotos.value[index - 1]?.id ?? null
	if (await hidePhoto(photoId) && lightboxPhotoId.value === photoId) {
		lightboxPhotoId.value = nextId
		if (nextId === null) {
			lightboxClusterIds.value = null
		}
	}
}

function openAddStop(date: string | null = null): void {
	addStopDate.value = date
	showAddStop.value = true
}

async function createStop(fields: CreateStopFields): Promise<void> {
	if (await addStop(fields)) {
		showAddStop.value = false
	}
}

function openEditStop(stop: TripStop): void {
	editingStop.value = stop
	showEditStop.value = true
}

async function saveStopDetails(stopId: string, fields: UpdateStopFields): Promise<void> {
	savingStop.value = true
	try {
		await updateStop(stopId, fields)
		showEditStop.value = false
	} finally {
		savingStop.value = false
	}
}

async function updateDates(startDate: string | null, endDate: string | null): Promise<void> {
	if (await saveDates(startDate, endDate)) {
		showEditDates.value = false
	}
}

async function attachPhotos(source: TripPhotoSource): Promise<void> {
	if (await importPhotos(source)) {
		showImportPhotos.value = false
	}
}

function chooseGpxFile(): void {
	gpxInput.value?.click()
}

async function onGpxSelected(event: Event): Promise<void> {
	const input = event.target as HTMLInputElement
	const file = input.files?.[0]
	input.value = ''
	if (file !== undefined) {
		await importGpxFile(file)
	}
}

async function rename(name: string): Promise<void> {
	if (trip.value === null) {
		return
	}
	try {
		await trips.rename(trip.value.id, name)
	} catch (error) {
		reportError(t('tripbook', 'Could not rename the trip'), error)
	}
}

async function remove(): Promise<void> {
	if (trip.value === null) {
		return
	}
	try {
		await trips.remove(trip.value.id)
		await router.push({ name: RouteName.Places })
	} catch (error) {
		reportError(t('tripbook', 'Could not delete the trip'), error)
	}
}
</script>

<template>
	<NcAppContent :pageHeading="trip?.name ?? t('tripbook', 'Trip')">
		<NcLoadingIcon v-if="loading && trip === null" class="trip-view__loading" />
		<NcEmptyContent v-else-if="notFound || trip === null" :name="t('tripbook', 'Trip not found')">
			<template #icon>
				<TripIcon />
			</template>
		</NcEmptyContent>
		<div v-else class="trip-view">
			<TripHeader
				:trip="trip"
				:photos="trip.photos"
				:stops="trip.stops"
				:importing="importing"
				:importingGpx="importingGpx"
				:refreshing="refreshing"
				@rename="rename"
				@delete="remove"
				@share="showShare = true"
				@editDates="showEditDates = true"
				@addStop="openAddStop(null)"
				@addPhotos="showImportPhotos = true"
				@addNewPhotos="addNewPhotos"
				@importGpx="chooseGpxFile"
				@refreshMetadata="refreshPhotoMetadata"
				@openHidden="showingHidden = true"
				@print="printTrip" />
			<input
				ref="gpxInput"
				type="file"
				accept=".gpx,application/gpx+xml,application/xml,text/xml"
				class="trip-view__file-input"
				tabindex="-1"
				aria-hidden="true"
				@change="onGpxSelected">
			<TripFigures :figures="figures" />
			<MarkdownNote
				class="trip-view__notes"
				:value="trip.notes"
				:label="t('tripbook', 'Trip notes')"
				:addLabel="t('tripbook', 'Add trip notes')"
				@save="saveNotes" />
			<TripDayBar
				v-if="days.length > 1"
				:days="days"
				:selected="activeDay"
				@select="selectDay" />
			<TripMap
				ref="tripMap"
				:photos="shownMapPhotos"
				:stops="shownStops"
				:route="shownRoute"
				:focusKey="activeDay"
				:styleUrl="mapStyleUrl"
				:printing="printing"
				@open="openPhoto"
				@openCluster="openCluster"
				@openStop="scrollToStop" />
			<NcNoteCard v-if="previewMissing" type="info">
				{{ heicPreviews
					? t('tripbook', 'Nextcloud could not make a preview of some photos, so those are not shown. The Nextcloud log tells why.')
					: t('tripbook', 'This server makes no previews of HEIC photos (the format of iPhones), so those are not shown. An administrator can turn them on by enabling the HEIC preview provider of Nextcloud.') }}
			</NcNoteCard>
			<TripDays
				ref="tripDays"
				:key="trip.id"
				:days="shownDays"
				:route="shownRoute"
				:firstDate="firstDate"
				:dayNotes="trip.dayNotes"
				:places="tripPlaces.places"
				:printAll="printing"
				@open="openPhoto"
				@focusStop="focusStopOnMap"
				@missing="previewMissing = true"
				@addStop="openAddStop"
				@editStop="openEditStop"
				@reorderDay="reorderStops"
				@renameStop="renameStop"
				@saveStopNote="saveStopNote"
				@saveDayNote="saveDayNote"
				@mergeStops="mergeStops"
				@deleteStop="deleteStop"
				@decidePlace="decidePlace"
				@saveAsPlace="createPlaceFromStop" />
			<NcEmptyContent
				v-if="days.length === 0 && stops.length === 0 && browsed.length === 0"
				:name="t('tripbook', 'No stops or photos yet')"
				:description="t('tripbook', 'Add stops from your places to build this trip.')">
				<template #icon>
					<TripIcon />
				</template>
				<template #action>
					<div class="trip-view__empty-actions">
						<NcButton variant="primary" @click="openAddStop(null)">
							{{ t('tripbook', 'Add stop') }}
						</NcButton>
						<NcButton :disabled="importingGpx" @click="chooseGpxFile">
							{{ t('tripbook', 'Import GPX') }}
						</NcButton>
					</div>
				</template>
			</NcEmptyContent>
			<PhotoLightbox
				v-model:index="lightboxIndex"
				:photos="lightboxPhotos"
				:stops="stops"
				:route="shownRoute"
				:mapStyleUrl="mapStyleUrl"
				@focusOnMap="focusPointOnMap">
				<template #actions="{ photo }">
					<TripPhotoMoves
						:moves="photoMoves(stops, photo)"
						:isCover="trip.coverPhotoId === photo.id"
						@setCover="setCover(photo.id)"
						@hide="hideShownPhoto(photo.id)"
						@split="splitStop($event, photo.id)"
						@move="movePhoto(photo.id, $event)" />
				</template>
			</PhotoLightbox>
			<HiddenPhotosDialog
				v-if="showingHidden"
				v-model:open="showingHidden"
				:photos="hiddenPhotos"
				@restore="restorePhoto" />
			<TripDatesDialog
				v-if="showEditDates"
				v-model:open="showEditDates"
				:startDate="trip.startDate"
				:endDate="trip.endDate"
				:inferredRange="tripRange(trip, trip.photos, trip.stops)"
				:saving="savingDates"
				@save="updateDates" />
			<ImportPhotosDialog
				v-if="showImportPhotos"
				v-model:open="showImportPhotos"
				:importing="importing"
				@import="attachPhotos" />
			<AddStopDialog
				v-if="showAddStop"
				v-model:open="showAddStop"
				:initialDate="addStopDate"
				:saving="addingStop"
				@add="createStop" />
			<EditStopDialog
				v-if="showEditStop"
				v-model:open="showEditStop"
				:stop="editingStop?.stop ?? null"
				:hasPhotos="(editingStop?.photos.length ?? 0) > 0"
				:saving="savingStop"
				@save="saveStopDetails" />
			<TripShareDialog
				v-if="showShare"
				v-model:open="showShare"
				:tripId="trip.id" />
		</div>
	</NcAppContent>
</template>

<style scoped lang="scss">
.trip-view {
	--trip-header-inset: calc(var(--default-clickable-area) + var(--default-grid-baseline) * 2);
	--trip-day-bar-inset: var(--trip-header-inset);
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 6);
	max-width: 1200px;
	margin: 0 auto;
	padding: calc(var(--default-grid-baseline) * 4) calc(var(--default-grid-baseline) * 4) calc(var(--default-grid-baseline) * 10);

	// Leaves room for Nextcloud's floating navigation toggle over the start of the content,
	// keeping the title, figures, notes and sticky day bar aligned (also on coverless trips).
	:deep(.trip-header__title),
	:deep(.trip-figures),
	&__notes {
		padding-inline-start: var(--trip-header-inset);
	}

	&__loading {
		margin-top: calc(var(--default-grid-baseline) * 10);
	}

	&__file-input {
		display: none;
	}

	&__empty-actions {
		display: flex;
		flex-wrap: wrap;
		justify-content: center;
		gap: calc(var(--default-grid-baseline) * 2);
	}
}
</style>
