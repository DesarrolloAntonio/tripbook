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

import { showSuccess } from '@nextcloud/dialogs'
import { computed, onMounted, reactive, ref } from 'vue'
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
	collectPlacesGuideCoverEntries,
	DEFAULT_PLACE_EXPORT_OPTIONS,
	DEFAULT_PLACES_GUIDE_OPTIONS,
} from '../utils/export/placeDossier.ts'
import { travelText } from '../utils/formatTravel.ts'

const open = defineModel<boolean>('open', { required: true })

const props = defineProps<{
	mode: 'place' | 'guide'
	place?: Place
	travel?: PlaceTravel | null
	captureMapImage?: () => string | null
	guideTitle?: string
	guideDescription?: string | null
	guideFilter?: PlaceFilter
	guidePlaces?: PlaceSummary[]
	guideHasMore?: boolean
	guideFilterSummary?: string | null
}>()

useEscapeToClose(open)

const MAX_GUIDE_PLACES = 2000
const PAGE_SIZE = 200
const PHOTO_THUMB_WIDTH = 800
const PHOTO_THUMB_HEIGHT = 600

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

// Guide data (pre-populated from store, optionally extended to all pages on export)
const allGuidePlaces = ref<PlaceSummary[]>(props.guidePlaces ?? [])

const placeOptions = reactive({ ...DEFAULT_PLACE_EXPORT_OPTIONS })
const guideOptions = reactive({ ...DEFAULT_PLACES_GUIDE_OPTIONS })

const isSingle = computed(() => props.mode === 'place')
const isVisualFormat = computed(() => format.value === 'pdf' || format.value === 'html')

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
		disabled: loading.value || exporting.value || (isSingle.value ? !props.place : allGuidePlaces.value.length === 0),
		callback: () => {
			void runExport()
		},
	},
])

onMounted(async () => {
	if (isSingle.value && props.place) {
		loading.value = true
		capturedMapImage.value = props.captureMapImage?.() ?? null
		if (capturedMapImage.value === null) {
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
		allGuidePlaces.value = [...(props.guidePlaces ?? [])]
		if (props.guideHasMore && props.guideFilter !== undefined) {
			loading.value = true
			try {
				await loadRemainingGuidePages(props.guideFilter)
			} catch (error) {
				reportError(t('tripbook', 'Could not load all matching places'), error)
			} finally {
				loading.value = false
			}
		}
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

async function runExport(): Promise<void> {
	if (exporting.value) {
		return
	}
	exporting.value = true
	try {
		if (isSingle.value && props.place) {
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
				let resolved: Map<string, string> | undefined
				if (chosen.embedPhotosInHtml && chosen.includePhotos) {
					resolved = await resolveImageDataUris(collectPlaceExportPhotoEntries(data, chosen))
				}
				const html = buildPlaceStandaloneHtml(data, chosen, resolved)
				downloadTextFile(html, exportFilename(props.place.name, 'html', 'place'), 'text/html;charset=utf-8')
				showSuccess(t('tripbook', 'Offline HTML exported'))
				open.value = false
				return
			}

			const bodyHtml = buildPlaceDossierBodyHtml(data, chosen)
			open.value = false
			await printHtmlDossier(bodyHtml, props.place.name)
			return
		}

		// Collection / Places guide export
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
			let resolved: Map<string, string> | undefined
			if (chosen.embedPhotosInHtml && chosen.includeThumbnails) {
				resolved = await resolveImageDataUris(collectPlacesGuideCoverEntries(guide, chosen), 480, 0.78)
			}
			const html = buildPlacesGuideStandaloneHtml(guide, chosen, resolved)
			downloadTextFile(html, exportFilename(guide.title, 'html', 'places'), 'text/html;charset=utf-8')
			showSuccess(t('tripbook', 'Offline HTML guide exported'))
			open.value = false
			return
		}

		const bodyHtml = buildPlacesGuideBodyHtml(guide, chosen)
		open.value = false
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
				<p v-if="!isSingle" class="place-export__summary">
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
								:disabled="exporting">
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
						<NcCheckboxRadioSwitch
							v-if="isVisualFormat && capturedMapImage !== null"
							v-model="placeOptions.includeMap"
							:disabled="exporting">
							{{ t('tripbook', 'Include map') }}
						</NcCheckboxRadioSwitch>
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
						<NcCheckboxRadioSwitch v-model="guideOptions.includeDescriptions" :disabled="exporting">
							{{ t('tripbook', 'Include descriptions & notes') }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							v-if="isVisualFormat"
							v-model="guideOptions.includeThumbnails"
							:disabled="exporting">
							{{ t('tripbook', 'Include cover thumbnails') }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							v-if="format === 'html' && guideOptions.includeThumbnails"
							v-model="guideOptions.embedPhotosInHtml"
							:disabled="exporting">
							{{ t('tripbook', 'Embed thumbnails inside HTML (works completely offline)') }}
						</NcCheckboxRadioSwitch>
					</div>
				</fieldset>

				<NcNoteCard v-if="format === 'pdf'" type="info">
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

	&__format {
		display: flex;
		flex-direction: column;
		gap: 2px;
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
