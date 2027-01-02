<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PlaceFilter } from '../api/places.ts'
import type { Photo, Place, PlaceSummary, PlaceTravel, PlaceVisit } from '../api/types.ts'
import type {
	PlaceExportData,
	PlaceExportFormat,
	PlacesGuideExportData,
} from '../utils/export/placeDossier.ts'

import { showInfo, showSuccess } from '@nextcloud/dialogs'
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { listMemberships } from '../api/memberships.ts'
import { listPhotos, photoPreviewUrl } from '../api/photos.ts'
import { listPlaces, listPlaceVisits } from '../api/places.ts'
import { useEscapeToClose } from '../composables/useEscapeToClose.ts'
import { n, t } from '../l10n.ts'
import { reportError } from '../reportError.ts'
import { useCategoriesStore } from '../stores/categories.ts'
import { useCollectionsStore } from '../stores/collections.ts'
import { useSettingsStore } from '../stores/settings.ts'
import { CARD_PREVIEW_WIDTH, coverPreviewSize, HERO_PREVIEW_WIDTH } from '../utils/coverPreview.ts'
import {
	downloadTextFile,
	exportFilename,
	printHtmlDossier,
	resolveImageDataUris,
} from '../utils/export/exportHelpers.ts'
import {
	buildPlaceDossierBodyHtml,
	buildPlaceMarkdown,
	buildPlacesGeoJson,
	buildPlacesGuideBodyHtml,
	buildPlacesGuideMarkdown,
	buildPlacesGuideStandaloneHtml,
	buildPlaceStandaloneHtml,
	collectPlaceExportPhotoEntries,
	DEFAULT_PLACE_EXPORT_OPTIONS,
	DEFAULT_PLACES_GUIDE_OPTIONS,
	planPlacesGuideCovers,
} from '../utils/export/placeDossier.ts'
import { travelText } from '../utils/formatTravel.ts'

const open = defineModel<boolean>('open', { required: true })

const props = withDefaults(defineProps<{
	mode: 'place' | 'guide'
	place?: Place
	travel?: PlaceTravel | null
	hasMap?: boolean | null
	captureMapImage?: () => Promise<string | null> | string | null
	guideTitle?: string
	guideDescription?: string | null
	guideFilter?: PlaceFilter
	guidePlaces?: PlaceSummary[]
	guideHasMore?: boolean
	guideFilterSummary?: string | null
}>(), {
	hasMap: null,
	captureMapImage: undefined,
	place: undefined,
	travel: undefined,
	guideTitle: undefined,
	guideDescription: undefined,
	guideFilter: undefined,
	guidePlaces: undefined,
	guideHasMore: false,
	guideFilterSummary: undefined,
})

useEscapeToClose(open)

const MAX_GUIDE_PLACES = 2000
const PAGE_SIZE = 200
const PHOTO_THUMB_WIDTH = 800
const PHOTO_THUMB_HEIGHT = 600

type MapCaptureState = 'idle' | 'capturing' | 'ready' | 'failed'

const categories = useCategoriesStore()
const collections = useCollectionsStore()
const settings = useSettingsStore()

const loading = ref(false)
const exporting = ref(false)
const format = ref<PlaceExportFormat>('pdf')

// Single-place data loaded on mount
const photos = ref<Photo[]>([])
const visits = ref<PlaceVisit[]>([])
const placeCollectionNames = ref<string[]>([])
const capturedMapImage = ref<string | null>(null)
const mapCaptureState = ref<MapCaptureState>('idle')
let mapCapturePromise: Promise<string | null> | null = null

// Guide data (pre-populated from store, extended to all pages on mount; blocks export if incomplete)
const allGuidePlaces = ref<PlaceSummary[]>(props.guidePlaces ?? [])
const guideLoadError = ref(false)

const placeOptions = reactive({ ...DEFAULT_PLACE_EXPORT_OPTIONS })
const guideOptions = reactive({ ...DEFAULT_PLACES_GUIDE_OPTIONS })

const isSingle = computed(() => props.mode === 'place')
const isVisualFormat = computed(() => format.value === 'pdf' || format.value === 'html')
const mapAvailable = computed(() => {
	if (!isSingle.value) {
		return false
	}
	if (props.hasMap !== null) {
		return props.hasMap
	}
	return Boolean(props.place && props.place.latitude !== null && props.place.longitude !== null && props.captureMapImage !== undefined)
})

const dialogTitle = computed(() => isSingle.value
	? t('tripbook', 'Export place')
	: t('tripbook', 'Export places'))

const formatChoices = computed<Array<{ value: PlaceExportFormat, label: string, description: string }>>(() => [
	{
		value: 'pdf',
		label: t('tripbook', 'PDF / Print'),
		description: isSingle.value
			? t('tripbook', 'Opens a clean place sheet ready to save as PDF or print.')
			: t('tripbook', 'Opens a clean printable guide of these places ready to save as PDF.'),
	},
	{
		value: 'html',
		label: t('tripbook', 'Offline HTML (.html)'),
		description: t('tripbook', 'Downloads a single self-contained file to read offline on your phone or computer.'),
	},
	{
		value: 'markdown',
		label: t('tripbook', 'Markdown (.md)'),
		description: t('tripbook', 'Clean Markdown with coordinates, links and notes for Notes or Obsidian.'),
	},
	{
		value: 'geojson',
		label: t('tripbook', 'GeoJSON (.geojson)'),
		description: t('tripbook', 'Standard geographic data file compatible with Tripbook import, QGIS, uMap and GPS apps.'),
	},
])

const primaryLabel = computed(() => {
	if (exporting.value) {
		return t('tripbook', 'Preparing export…')
	}
	switch (format.value) {
		case 'pdf': return t('tripbook', 'Print / Save as PDF')
		case 'html': return t('tripbook', 'Download HTML')
		case 'markdown': return t('tripbook', 'Download Markdown')
		default: return t('tripbook', 'Download GeoJSON')
	}
})

const buttons = computed(() => [
	{
		label: t('tripbook', 'Cancel'),
		disabled: exporting.value,
		callback: () => {
			open.value = false
		},
	},
	{
		label: primaryLabel.value,
		variant: 'primary' as const,
		disabled: loading.value
			|| exporting.value
			|| (isSingle.value ? !props.place : (guideLoadError.value || allGuidePlaces.value.length === 0)),
		callback: () => {
			void runExport()
		},
	},
])

function startMapCapture(): Promise<string | null> {
	if (!mapAvailable.value || props.captureMapImage === undefined) {
		mapCaptureState.value = 'idle'
		capturedMapImage.value = null
		return Promise.resolve(null)
	}
	mapCaptureState.value = 'capturing'
	const attempt = Promise.resolve()
		.then(() => props.captureMapImage?.() ?? null)
		.then((img) => {
			capturedMapImage.value = img
			mapCaptureState.value = img !== null ? 'ready' : 'failed'
			return img
		})
		.catch(() => {
			capturedMapImage.value = null
			mapCaptureState.value = 'failed'
			return null
		})
	mapCapturePromise = attempt
	return attempt
}

async function loadAllGuidePages(): Promise<void> {
	allGuidePlaces.value = [...(props.guidePlaces ?? [])]
	guideLoadError.value = false
	if (!props.guideHasMore || props.guideFilter === undefined) {
		return
	}
	loading.value = true
	try {
		await loadRemainingGuidePages(props.guideFilter)
	} catch (error) {
		guideLoadError.value = true
		reportError(t('tripbook', 'Could not load all matching places'), error)
	} finally {
		loading.value = false
	}
}

onMounted(async () => {
	if (isSingle.value && props.place) {
		loading.value = true
		if (mapAvailable.value) {
			void startMapCapture()
		} else {
			placeOptions.includeMap = false
		}
		try {
			const [loadedPhotos, loadedVisits, memberships] = await Promise.all([
				listPhotos(props.place.id),
				listPlaceVisits(props.place.id),
				listMemberships({ placeId: props.place.id }),
			])
			photos.value = loadedPhotos
			visits.value = loadedVisits
			placeCollectionNames.value = memberships
				.map((membership) => collections.find(membership.collectionId)?.name)
				.filter((name): name is string => name !== undefined)
		} catch (error) {
			reportError(t('tripbook', 'Could not load all place details for export'), error)
		} finally {
			loading.value = false
		}
	} else if (!isSingle.value) {
		await loadAllGuidePages()
	}
})

async function loadRemainingGuidePages(filter: PlaceFilter): Promise<void> {
	const collected = [...allGuidePlaces.value]
	const seen = new Set(collected.map((item) => item.id))
	let offset = collected.length
	while (collected.length < MAX_GUIDE_PLACES) {
		const page = await listPlaces(filter, PAGE_SIZE, offset)
		if (page.items.length === 0) {
			break
		}
		for (const item of page.items) {
			if (!seen.has(item.id)) {
				seen.add(item.id)
				collected.push(item)
			}
		}
		offset += page.items.length
		if (page.items.length < PAGE_SIZE) {
			break
		}
	}
	allGuidePlaces.value = collected
}

function buildSinglePlaceData(place: Place): PlaceExportData {
	const heroSize = coverPreviewSize(HERO_PREVIEW_WIDTH)
	const coverPhotoId = place.coverPhotoId ?? photos.value[0]?.id ?? null
	const rawTravel = place.latitude === null ? null : travelText(props.travel ?? null, settings.homeSet)
	const travelSummary = props.travel?.status === 'ok' ? rawTravel : null
	return {
		place,
		categoryName: categories.lookOf(place.category).label,
		travelSummary,
		collections: placeCollectionNames.value,
		visits: visits.value,
		photos: photos.value,
		coverPhotoUrl: coverPhotoId === null ? null : photoPreviewUrl(coverPhotoId, heroSize.width, heroSize.height),
		mapImageDataUrl: capturedMapImage.value,
		photoUrlFor: (photoId: string) => photoPreviewUrl(photoId, PHOTO_THUMB_WIDTH, PHOTO_THUMB_HEIGHT),
	}
}

function buildGuideData(): PlacesGuideExportData {
	const cardSize = coverPreviewSize(CARD_PREVIEW_WIDTH)
	return {
		title: props.guideTitle?.trim() || t('tripbook', 'Places'),
		description: props.guideDescription ?? null,
		filterSummary: props.guideFilterSummary ?? null,
		places: allGuidePlaces.value,
		homeSet: settings.homeSet,
		categoryNameFor: (key: string) => categories.lookOf(key).label,
		coverUrlFor: (place: PlaceSummary) => place.coverPhotoId === null
			? null
			: photoPreviewUrl(place.coverPhotoId, cardSize.width, cardSize.height),
	}
}

function buildOmittedNotice(failedCount: number, cappedCount: number): string | null {
	const parts: string[] = []
	if (cappedCount > 0) {
		parts.push(n('tripbook', '%n photo was omitted to keep this offline file compact.', '%n photos were omitted to keep this offline file compact.', cappedCount))
	}
	if (failedCount > 0) {
		parts.push(n('tripbook', '%n photo could not be embedded.', '%n photos could not be embedded.', failedCount))
	}
	return parts.length > 0 ? parts.join(' ') : null
}

async function runExport(): Promise<void> {
	if (exporting.value) {
		return
	}
	exporting.value = true
	try {
		if (isSingle.value && props.place) {
			if (isVisualFormat.value && placeOptions.includeMap && mapCaptureState.value === 'capturing' && mapCapturePromise !== null) {
				await mapCapturePromise
			}
			const data = buildSinglePlaceData(props.place)
			const chosen = { ...placeOptions }

			if (format.value === 'geojson') {
				const geojson = buildPlacesGeoJson([props.place], (key) => categories.lookOf(key).label)
				downloadTextFile(geojson, exportFilename(props.place.name, 'geojson', 'place'), 'application/geo+json;charset=utf-8')
				showSuccess(t('tripbook', 'GeoJSON exported'))
				open.value = false
				return
			}
			if (format.value === 'markdown') {
				const md = buildPlaceMarkdown(data, chosen)
				downloadTextFile(md, exportFilename(props.place.name, 'md', 'place'), 'text/markdown;charset=utf-8')
				showSuccess(t('tripbook', 'Markdown exported'))
				open.value = false
				return
			}
			if (format.value === 'html') {
				let resolved = new Map<string, string>()
				let omittedNote: string | null = null
				if (chosen.embedPhotosInHtml && chosen.includePhotos) {
					const entries = collectPlaceExportPhotoEntries(data, chosen)
					resolved = await resolveImageDataUris(entries, 760, 0.78)
					const failedCount = Math.max(0, entries.length - resolved.size)
					omittedNote = buildOmittedNotice(failedCount, 0)
				}
				const html = buildPlaceStandaloneHtml(data, chosen, resolved, undefined, omittedNote)
				downloadTextFile(html, exportFilename(props.place.name, 'html', 'place'), 'text/html;charset=utf-8')
				if (omittedNote !== null) {
					showInfo(`${t('tripbook', 'Offline HTML exported')} — ${omittedNote}`)
				} else {
					showSuccess(t('tripbook', 'Offline HTML exported'))
				}
				open.value = false
				return
			}

			const bodyHtml = buildPlaceDossierBodyHtml(data, chosen)
			open.value = false
			await nextTick()
			await printHtmlDossier(bodyHtml, props.place.name)
			return
		}

		// Collection / Places guide export
		if (guideLoadError.value) {
			return
		}
		const guide = buildGuideData()
		const chosen = { ...guideOptions }

		if (format.value === 'geojson') {
			const geojson = buildPlacesGeoJson(guide.places, guide.categoryNameFor)
			downloadTextFile(geojson, exportFilename(guide.title, 'geojson', 'places'), 'application/geo+json;charset=utf-8')
			showSuccess(t('tripbook', 'GeoJSON exported'))
			open.value = false
			return
		}
		if (format.value === 'markdown') {
			const md = buildPlacesGuideMarkdown(guide, chosen)
			downloadTextFile(md, exportFilename(guide.title, 'md', 'places'), 'text/markdown;charset=utf-8')
			showSuccess(t('tripbook', 'Markdown exported'))
			open.value = false
			return
		}
		if (format.value === 'html') {
			let resolved = new Map<string, string>()
			let omittedNote: string | null = null
			if (chosen.embedPhotosInHtml && chosen.includeThumbnails) {
				const plan = planPlacesGuideCovers(guide, chosen)
				resolved = await resolveImageDataUris(plan.entries, 480, 0.76)
				const failedCount = Math.max(0, plan.entries.length - resolved.size)
				omittedNote = buildOmittedNotice(failedCount, plan.cappedCount)
			}
			const html = buildPlacesGuideStandaloneHtml(guide, chosen, resolved, undefined, omittedNote)
			downloadTextFile(html, exportFilename(guide.title, 'html', 'places'), 'text/html;charset=utf-8')
			if (omittedNote !== null) {
				showInfo(`${t('tripbook', 'Offline HTML guide exported')} — ${omittedNote}`)
			} else {
				showSuccess(t('tripbook', 'Offline HTML guide exported'))
			}
			open.value = false
			return
		}

		const bodyHtml = buildPlacesGuideBodyHtml(guide, chosen)
		open.value = false
		await nextTick()
		await printHtmlDossier(bodyHtml, guide.title)
	} catch (error) {
		reportError(t('tripbook', 'Could not export places'), error)
	} finally {
		exporting.value = false
	}
}
</script>

<template>
	<NcDialog
		v-model:open="open"
		size="normal"
		dialogClasses="place-export-dialog"
		:name="dialogTitle"
		:buttons="buttons"
		:closeOnClickOutside="!exporting">
		<div class="place-export">
			<div v-if="loading" class="place-export__loading">
				<NcLoadingIcon :size="24" />
				<span>{{ t('tripbook', 'Loading places…') }}</span>
			</div>
			<template v-else>
				<NcNoteCard v-if="!isSingle && guideLoadError" type="error" class="place-export__error">
					<p>{{ t('tripbook', 'Could not load every place in this collection. Export is disabled to avoid downloading an incomplete file.') }}</p>
					<NcButton variant="secondary" @click="loadAllGuidePages">
						{{ t('tripbook', 'Retry loading') }}
					</NcButton>
				</NcNoteCard>

				<p v-else-if="!isSingle" class="place-export__summary">
					{{ t('tripbook', 'Ready to export {count}.', { count: n('tripbook', '%n place', '%n places', allGuidePlaces.length) }) }}
				</p>

				<fieldset class="place-export__group">
					<legend class="place-export__legend">
						{{ t('tripbook', 'Format') }}
					</legend>
					<div class="place-export__formats">
						<div v-for="choice in formatChoices" :key="choice.value" class="place-export__format">
							<NcCheckboxRadioSwitch
								v-model="format"
								:value="choice.value"
								name="place-export-format"
								type="radio"
								:disabled="exporting || guideLoadError">
								{{ choice.label }}
							</NcCheckboxRadioSwitch>
							<p class="place-export__hint">
								{{ choice.description }}
							</p>
						</div>
					</div>
				</fieldset>

				<fieldset v-if="isSingle && format !== 'geojson'" class="place-export__group">
					<legend class="place-export__legend">
						{{ t('tripbook', 'Options') }}
					</legend>
					<div class="place-export__options">
						<div v-if="isVisualFormat && mapAvailable" class="place-export__map-row">
							<NcCheckboxRadioSwitch
								v-model="placeOptions.includeMap"
								:disabled="exporting">
								{{ mapCaptureState === 'capturing'
									? t('tripbook', 'Include map (preparing…)')
									: t('tripbook', 'Include map') }}
							</NcCheckboxRadioSwitch>
							<NcNoteCard
								v-if="placeOptions.includeMap && mapCaptureState === 'failed'"
								type="warning"
								class="place-export__map-warning">
								<p>{{ t('tripbook', 'Could not capture the map image. Wait until the map finishes loading and retry, or export without the map.') }}</p>
								<NcButton
									variant="secondary"
									:disabled="exporting"
									@click="startMapCapture">
									{{ t('tripbook', 'Retry map capture') }}
								</NcButton>
							</NcNoteCard>
						</div>
						<NcCheckboxRadioSwitch
							v-if="isVisualFormat && (photos.length > 0 || place?.coverPhotoId)"
							v-model="placeOptions.includePhotos"
							:disabled="exporting">
							{{ t('tripbook', 'Include photos ({count})', { count: Math.max(photos.length, place?.coverPhotoId ? 1 : 0) }) }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							v-if="format === 'html' && placeOptions.includePhotos && (photos.length > 0 || place?.coverPhotoId)"
							v-model="placeOptions.embedPhotosInHtml"
							:disabled="exporting">
							{{ t('tripbook', 'Embed thumbnails inside HTML (works completely offline)') }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							v-if="visits.length > 0"
							v-model="placeOptions.includeVisits"
							:disabled="exporting">
							{{ t('tripbook', 'Include trip visits ({count})', { count: visits.length }) }}
						</NcCheckboxRadioSwitch>
					</div>
				</fieldset>

				<fieldset v-else-if="!isSingle && format !== 'geojson'" class="place-export__group">
					<legend class="place-export__legend">
						{{ t('tripbook', 'Options') }}
					</legend>
					<div class="place-export__options">
						<NcCheckboxRadioSwitch v-model="guideOptions.includeDescriptions" :disabled="exporting || guideLoadError">
							{{ t('tripbook', 'Include descriptions & notes') }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							v-if="isVisualFormat"
							v-model="guideOptions.includeThumbnails"
							:disabled="exporting || guideLoadError">
							{{ t('tripbook', 'Include cover thumbnails') }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							v-if="format === 'html' && guideOptions.includeThumbnails"
							v-model="guideOptions.embedPhotosInHtml"
							:disabled="exporting || guideLoadError">
							{{ t('tripbook', 'Embed thumbnails inside HTML (works completely offline)') }}
						</NcCheckboxRadioSwitch>
					</div>
				</fieldset>

				<NcNoteCard v-if="format === 'pdf' && !guideLoadError" type="info">
					{{ t('tripbook', 'Choose "Save as PDF" in your browser print dialog. Coordinates, addresses and map links remain selectable and clickable.') }}
				</NcNoteCard>
			</template>
		</div>
	</NcDialog>
</template>

<style scoped lang="scss">
.place-export {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 4);
	padding: calc(var(--default-grid-baseline) * 2) 0;

	&__loading {
		display: flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
		color: var(--color-text-maxcontrast);
		padding: calc(var(--default-grid-baseline) * 4) 0;
	}

	&__summary {
		margin: 0;
		color: var(--color-text-maxcontrast);
	}

	&__group {
		margin: 0;
		padding: 0;
		border: none;
	}

	&__legend {
		font-weight: 700;
		margin-bottom: calc(var(--default-grid-baseline) * 2);
		padding: 0;
	}

	&__formats,
	&__options {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 1.5);
	}

	&__format,
	&__map-row {
		display: flex;
		flex-direction: column;
		gap: 4px;
	}

	&__error,
	&__map-warning {
		p {
			margin: 0 0 calc(var(--default-grid-baseline) * 2);
		}
	}

	&__hint {
		margin: 0;
		padding-inline-start: 28px;
		font-size: var(--font-size-small);
		color: var(--color-text-maxcontrast);
	}
}
</style>

<style lang="scss">
.place-export-dialog {
	.dialog__actions {
		flex-wrap: wrap;
		gap: calc(var(--default-grid-baseline) * 2);

		.button-vue {
			flex-shrink: 0;
		}
	}
}
</style>
