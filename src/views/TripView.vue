<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { CreateStopFields, TripPhotoSource, UpdateStopFields } from '../api/types.ts'
import type { TripStop } from '../models/tripStops.ts'

import { computed, nextTick, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import TripIcon from 'vue-material-design-icons/BagSuitcaseOutline.vue'
import AddStopDialog from '../components/AddStopDialog.vue'
import EditStopDialog from '../components/EditStopDialog.vue'
import GpxDuplicateDialog from '../components/GpxDuplicateDialog.vue'
import HiddenPhotosDialog from '../components/HiddenPhotosDialog.vue'
import ImportPhotosDialog from '../components/ImportPhotosDialog.vue'
import MarkdownNote from '../components/MarkdownNote.vue'
import PhotoLightbox from '../components/PhotoLightbox.vue'
import TripAlbumSyncDialog from '../components/TripAlbumSyncDialog.vue'
import TripBookings from '../components/TripBookings.vue'
import TripChecklist from '../components/TripChecklist.vue'
import TripCoverDialog from '../components/TripCoverDialog.vue'
import TripDatesDialog from '../components/TripDatesDialog.vue'
import TripDayBar from '../components/TripDayBar.vue'
import TripDays from '../components/TripDays.vue'
import TripExpenses from '../components/TripExpenses.vue'
import TripExportDialog from '../components/TripExportDialog.vue'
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
import { useTripViewState } from '../composables/useTripViewState.ts'
import { t } from '../l10n.ts'
import { logger } from '../logger.ts'
import { groupByDay, tripRange } from '../models/trip.ts'
import { dayDistanceSummary, hasRoutablePoints, isRouteEstimated, photoMoves } from '../models/tripStops.ts'
import { reportError } from '../reportError.ts'
import { RouteName } from '../routeNames.ts'
import { useSettingsStore } from '../stores/settings.ts'
import { useTripPlacesStore } from '../stores/tripPlaces.ts'
import { useTripsStore } from '../stores/trips.ts'
import { ALL_DAYS } from '../utils/stopLabels.ts'

const route = useRoute()
const router = useRouter()
const trips = useTripsStore()
const settingsStore = useSettingsStore()
const { mapStyleUrl, heicPreviews, immichPublicUrl } = settingsStore.config

const loading = ref(true)
const notFound = ref(false)
/** A photo of the trip has no preview. */
const previewMissing = ref(false)
const showingHidden = ref(false)
const showCoverPicker = ref(false)
const showAddStop = ref(false)
const addStopDate = ref<string | null>(null)
const showEditDates = ref(false)
const showImportPhotos = ref(false)
const showAlbumSync = ref(false)
const showShare = ref(false)
const showExport = ref(false)
const editingStop = ref<TripStop | null>(null)
const showEditStop = ref(false)
const savingStop = ref(false)
const tripHeader = ref<InstanceType<typeof TripHeader> | null>(null)
const tripDays = ref<InstanceType<typeof TripDays> | null>(null)
const tripMap = ref<InstanceType<typeof TripMap> | null>(null)
const gpxInput = ref<HTMLInputElement | null>(null)
const photoUploadInput = ref<HTMLInputElement | null>(null)
const uploadTargetStopId = ref<string | null>(null)

const trip = computed(() => trips.current?.id === route.params.tripId ? trips.current : null)
const { stops, days, browsed, route: tripRoute, figures } = useTripStops(trip)
const { renameStop, saveStopNote, updateStop, reorderStops, deleteStop, mergeStops, splitStop, movePhoto, decidePlace } = useStopEditing()
const { importing, importingGpx, pendingGpxImport, refreshing, addingStop, savingDates, savingBudget, savingCover, setCover, hidePhoto, restorePhoto, addNewPhotos, syncLinkedAlbum, linkPhotosAlbum, linkFolder, linkImmichAlbum, unlinkSource, importPhotos, uploadPhotos, addFilesFromPicker, refreshPhotoMetadata, importGpxFile, confirmGpxImport, cancelGpxImport, saveDates, saveBudget, saveNotes, saveDayNote, addStop } = useTripActions()
const tripPlaces = useTripPlacesStore()
const { createPlaceFromStop } = usePlaceNavigation()
const { printing, printTrip } = usePrintMode(() => tripMap.value?.prepareForPrint?.())

const hiddenPhotos = computed(() => trip.value?.photos.filter((photo) => photo.hidden) ?? [])
const allTripPhotos = computed(() => trip.value?.photos ?? [])
const effectiveCoverId = computed(() => {
	const chosen = trip.value?.coverPhotoId ?? null
	if (chosen !== null && allTripPhotos.value.some((photo) => !photo.hidden && photo.id === chosen)) {
		return chosen
	}
	return groupByDay(allTripPhotos.value)[0]?.photos[0]?.id ?? null
})

const {
	activeDay,
	firstDate,
	shownDays,
	shownStops,
	shownMapPhotos,
	shownRoute,
	selectDay,
	resetDay,
	lightboxPhotos,
	lightboxIndex,
	openPhoto,
	openCluster,
	closeLightbox,
	nextPhotoAfter,
	replaceLightboxPhoto,
} = useTripViewState({
	days,
	allPhotos: allTripPhotos,
	allBrowsed: browsed,
	fullRoute: tripRoute,
	dayRouteFor: (day) => trips.dayRoutes[day],
	onUnfoldDay: (key) => tripDays.value?.unfold(key),
})

const dayDistance = computed(() => activeDay.value === ALL_DAYS
	? null
	: dayDistanceSummary(stops.value, shownDays.value[0], trips.route, trips.dayRoutes[activeDay.value]))

const shownFigures = computed(() => {
	if (activeDay.value === ALL_DAYS) {
		return figures.value
	}
	return {
		days: 0,
		stops: shownStops.value.length,
		photos: shownMapPhotos.value.length,
		distanceM: dayDistance.value?.distanceM ?? null,
	}
})

const distanceEstimated = computed(() => activeDay.value === ALL_DAYS
	? isRouteEstimated(trips.route)
	: (dayDistance.value?.estimated ?? false))

watch([activeDay, shownStops], ([day, dayStops]) => {
	if (day !== ALL_DAYS && hasRoutablePoints(dayStops)) {
		void trips.loadDayRoute(day)
	}
})

watch(showShare, (isOpen) => {
	if (isOpen && settingsStore.homeSet && settingsStore.settings === null) {
		void settingsStore.load().catch(() => {})
	}
})

watch(showCoverPicker, async (isOpen, wasOpen) => {
	if (!isOpen && wasOpen) {
		await nextTick()
		tripHeader.value?.focusChangeCover()
	}
})

watch(() => route.params.tripId, async (tripId) => {
	if (typeof tripId !== 'string') {
		return
	}
	loading.value = true
	notFound.value = false
	previewMissing.value = false
	cancelGpxImport()
	closeLightbox()
	resetDay()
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

function scrollToStop(stopId: string): void {
	void tripDays.value?.revealStop(stopId)
}

function focusStopOnMap(stopId: string): void {
	tripMap.value?.focusStop?.(stopId)
}

function focusPointOnMap(lat: number, lon: number): void {
	tripMap.value?.focusPoint?.(lat, lon)
}

async function hideShownPhoto(photoId: string): Promise<void> {
	const nextId = nextPhotoAfter(photoId)
	if (await hidePhoto(photoId)) {
		replaceLightboxPhoto(photoId, nextId)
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

async function chooseCover(photoId: string | null): Promise<void> {
	if (await setCover(photoId)) {
		showCoverPicker.value = false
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

async function onLinkPhotosAlbum(name: string, createNew: boolean): Promise<void> {
	if (await linkPhotosAlbum(name, createNew)) {
		showAlbumSync.value = false
	}
}

async function onLinkFolder(options: { folderId?: number, createFolderPath?: string }): Promise<void> {
	if (await linkFolder(options)) {
		showAlbumSync.value = false
	}
}

async function onLinkImmichAlbum(options: { albumId?: string, createAlbumName?: string }): Promise<void> {
	if (await linkImmichAlbum(options)) {
		showAlbumSync.value = false
	}
}

async function onUnlinkSource(): Promise<void> {
	if (await unlinkSource()) {
		showAlbumSync.value = false
	}
}

function chooseGpxFile(): void {
	gpxInput.value?.click()
}

function choosePhotoFiles(stopId: string | null = null): void {
	uploadTargetStopId.value = stopId
	photoUploadInput.value?.click()
}

async function onPhotosSelected(event: Event): Promise<void> {
	const input = event.target as HTMLInputElement
	const files = input.files ? [...input.files] : []
	input.value = ''
	const targetStop = uploadTargetStopId.value
	uploadTargetStopId.value = null
	if (files.length > 0) {
		await uploadPhotos(files, targetStop)
	}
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
				ref="tripHeader"
				:trip="trip"
				:photos="trip.photos"
				:stops="trip.stops"
				:importing="importing"
				:importingGpx="importingGpx"
				:refreshing="refreshing"
				@rename="rename"
				@delete="remove"
				@share="showShare = true"
				@changeCover="showCoverPicker = true"
				@editDates="showEditDates = true"
				@addStop="openAddStop(null)"
				@addPhotos="showImportPhotos = true"
				@addNewPhotos="addNewPhotos"
				@albumSync="showAlbumSync = true"
				@uploadPhotos="choosePhotoFiles(null)"
				@importGpx="chooseGpxFile"
				@refreshMetadata="refreshPhotoMetadata"
				@openHidden="showingHidden = true"
				@exportDossier="showExport = true"
				@print="printTrip" />
			<input
				ref="gpxInput"
				type="file"
				accept=".gpx,application/gpx+xml,application/xml,text/xml"
				class="trip-view__file-input"
				tabindex="-1"
				aria-hidden="true"
				@change="onGpxSelected">
			<input
				ref="photoUploadInput"
				type="file"
				accept="image/jpeg,image/png,image/webp,image/heic,image/*"
				multiple
				class="trip-view__photo-input"
				tabindex="-1"
				aria-hidden="true"
				@change="onPhotosSelected">
			<TripFigures :figures="shownFigures" :estimatedDistance="distanceEstimated" />
			<MarkdownNote
				class="trip-view__notes"
				:value="trip.notes"
				:label="t('tripbook', 'Trip notes')"
				:addLabel="t('tripbook', 'Add trip notes')"
				@save="saveNotes" />
			<TripBookings :tripId="trip.id" :defaultStartDate="trip.startDate" :printing="printing" />
			<TripExpenses
				:tripId="trip.id"
				:defaultDate="trip.startDate"
				:budgetAmount="trip.budgetAmount"
				:budgetCurrency="trip.budgetCurrency"
				:daysCount="figures.days"
				:savingBudget="savingBudget"
				:printing="printing"
				@saveBudget="saveBudget" />
			<TripChecklist :tripId="trip.id" :printing="printing" />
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
				:allStops="stops"
				:route="shownRoute"
				:fullRoute="trips.route"
				:firstDate="firstDate"
				:dayNotes="trip.dayNotes"
				:places="tripPlaces.places"
				:printAll="printing"
				@open="openPhoto"
				@focusStop="focusStopOnMap"
				@missing="previewMissing = true"
				@uploadStopPhotos="choosePhotoFiles($event)"
				@addStopFiles="addFilesFromPicker($event)"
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
				:immichPublicUrl="immichPublicUrl"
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
			<TripCoverDialog
				v-if="showCoverPicker"
				v-model:open="showCoverPicker"
				:days="days"
				:firstDate="firstDate"
				:currentCoverId="trip.coverPhotoId"
				:effectiveCoverId="effectiveCoverId"
				:saving="savingCover"
				@select="chooseCover" />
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
				:defaultStartDate="trip.startDate"
				:defaultEndDate="trip.endDate"
				@import="attachPhotos" />
			<TripAlbumSyncDialog
				v-if="showAlbumSync"
				v-model:open="showAlbumSync"
				:tripName="trip.name"
				:source="trip.source"
				:busy="importing"
				@syncNow="syncLinkedAlbum"
				@unlink="onUnlinkSource"
				@linkPhotosAlbum="onLinkPhotosAlbum"
				@linkFolder="onLinkFolder"
				@linkImmichAlbum="onLinkImmichAlbum" />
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
			<GpxDuplicateDialog
				v-if="pendingGpxImport !== null"
				:open="true"
				:duplicateCount="pendingGpxImport.duplicateCount"
				:totalCount="pendingGpxImport.total"
				:importing="importingGpx"
				@addNew="confirmGpxImport(true)"
				@addAll="confirmGpxImport(false)"
				@cancel="cancelGpxImport" />
			<TripShareDialog
				v-if="showShare"
				v-model:open="showShare"
				:tripId="trip.id"
				:home="settingsStore.settings?.home ?? null"
				:homeSet="settingsStore.homeSet"
				:stops="stops"
				:photos="allTripPhotos" />
			<TripExportDialog
				v-if="showExport"
				v-model:open="showExport"
				:trip="trip"
				:days="days"
				:stops="stops"
				:firstDate="firstDate"
				:figures="figures"
				:distanceEstimated="isRouteEstimated(trips.route)"
				:route="trips.route"
				:places="tripPlaces.places?.places ?? []"
				:coverPhotoId="effectiveCoverId"
				:hasMap="stops.some((stop) => stop.position !== null) || allTripPhotos.some((photo) => !photo.hidden && photo.latitude !== null && photo.longitude !== null)"
				:captureMapImage="() => tripMap?.captureImage?.() ?? null" />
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

	&__file-input,
	&__photo-input {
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
