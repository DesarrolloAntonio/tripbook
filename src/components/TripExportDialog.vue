<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type {
	ChecklistItem,
	Place,
	TripBooking,
	TripDetails,
	TripExpense,
	TripRoute,
} from '../api/types.ts'
import type { StopDay, TripFigures, TripStop } from '../models/tripStops.ts'
import type { TripExportData, TripExportFormat, TripExportPhotoMode } from '../utils/export/tripDossier.ts'

import { showInfo, showSuccess } from '@nextcloud/dialogs'
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { listBookings } from '../api/bookings.ts'
import { listChecklist } from '../api/checklists.ts'
import { listExpenses } from '../api/expenses.ts'
import { tripPhotoPreviewUrl } from '../api/trips.ts'
import { useEscapeToClose } from '../composables/useEscapeToClose.ts'
import { n, t } from '../l10n.ts'
import { reportError } from '../reportError.ts'
import {
	downloadTextFile,
	exportFilename,
	printHtmlDossier,
	resolveImageDataUris,
} from '../utils/export/exportHelpers.ts'
import {
	buildTripDossierBodyHtml,
	buildTripMarkdown,
	buildTripStandaloneHtml,
	DEFAULT_TRIP_EXPORT_OPTIONS,
	planTripExportPhotos,
} from '../utils/export/tripDossier.ts'

const open = defineModel<boolean>('open', { required: true })

const props = withDefaults(defineProps<{
	trip: TripDetails
	days: StopDay[]
	stops: TripStop[]
	firstDate: string | null
	figures: TripFigures
	distanceEstimated: boolean
	route: TripRoute | null
	places: Place[]
	coverPhotoId: string | null
	hasMap?: boolean | null
	captureMapImage?: () => Promise<string | null> | string | null
}>(), {
	hasMap: null,
	captureMapImage: undefined,
})

useEscapeToClose(open)

const COVER_WIDTH = 1600
const COVER_HEIGHT = 1000
const PHOTO_THUMB_WIDTH = 960
const PHOTO_THUMB_HEIGHT = 720

type MapCaptureState = 'idle' | 'capturing' | 'ready' | 'failed'

const loading = ref(true)
const exporting = ref(false)
const format = ref<TripExportFormat>('pdf')
const bookings = ref<TripBooking[]>([])
const expenses = ref<TripExpense[]>([])
const checklist = ref<ChecklistItem[]>([])
const capturedMapImage = ref<string | null>(null)
const mapCaptureState = ref<MapCaptureState>('idle')
let mapCapturePromise: Promise<string | null> | null = null

const options = reactive({ ...DEFAULT_TRIP_EXPORT_OPTIONS })

const hasVisiblePhotos = computed(() => props.trip.photos.some((photo) => !photo.hidden))
const hasBudget = computed(() => props.trip.budgetAmount !== null && props.trip.budgetAmount > 0 && props.trip.budgetCurrency !== null)
const hasExpensesData = computed(() => expenses.value.length > 0 || hasBudget.value)
const mapAvailable = computed(() => props.hasMap ?? (props.captureMapImage !== undefined))
const isVisualFormat = computed(() => format.value === 'pdf' || format.value === 'html')

const formatChoices = computed<Array<{ value: TripExportFormat, label: string, description: string }>>(() => [
	{
		value: 'pdf',
		label: t('tripbook', 'PDF / Print dossier'),
		description: t('tripbook', 'Opens a clean magazine-style print view ready to save as PDF or print on paper.'),
	},
	{
		value: 'html',
		label: t('tripbook', 'Offline HTML (.html)'),
		description: t('tripbook', 'Downloads a single self-contained file to read offline on your phone or computer.'),
	},
	{
		value: 'markdown',
		label: t('tripbook', 'Markdown (.md)'),
		description: t('tripbook', 'Portable plain text with tables and checklists for Nextcloud Notes, Obsidian or Notion.'),
	},
])

const photoModes = computed<Array<{ value: TripExportPhotoMode, label: string }>>(() => [
	{ value: 'highlights', label: t('tripbook', 'Cover & highlights (up to 4 per stop)') },
	{ value: 'all', label: t('tripbook', 'All visible photos') },
	{ value: 'none', label: t('tripbook', 'No photos') },
])

const primaryLabel = computed(() => {
	if (exporting.value) {
		return t('tripbook', 'Preparing export…')
	}
	if (format.value === 'pdf') {
		return t('tripbook', 'Print / Save as PDF')
	}
	if (format.value === 'html') {
		return t('tripbook', 'Download HTML')
	}
	return t('tripbook', 'Download Markdown')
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
		disabled: loading.value || exporting.value,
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

onMounted(async () => {
	if (mapAvailable.value) {
		void startMapCapture()
	} else {
		options.includeMap = false
	}
	try {
		const [loadedBookings, loadedExpenses, loadedChecklist] = await Promise.all([
			listBookings(props.trip.id),
			listExpenses(props.trip.id),
			listChecklist(props.trip.id),
		])
		bookings.value = loadedBookings
		expenses.value = loadedExpenses
		checklist.value = loadedChecklist
	} catch (error) {
		reportError(t('tripbook', 'Could not load all trip sections for export'), error)
	} finally {
		loading.value = false
	}
})

function buildExportData(): TripExportData {
	return {
		trip: props.trip,
		days: props.days,
		stops: props.stops,
		firstDate: props.firstDate,
		figures: props.figures,
		distanceEstimated: props.distanceEstimated,
		route: props.route,
		places: props.places,
		bookings: bookings.value,
		expenses: expenses.value,
		checklist: checklist.value,
		coverPhotoId: props.coverPhotoId,
		coverPhotoUrl: props.coverPhotoId === null ? null : tripPhotoPreviewUrl(props.coverPhotoId, COVER_WIDTH, COVER_HEIGHT),
		mapImageDataUrl: capturedMapImage.value,
		photoUrlFor: (photoId: string) => tripPhotoPreviewUrl(photoId, PHOTO_THUMB_WIDTH, PHOTO_THUMB_HEIGHT),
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
		if (isVisualFormat.value && options.includeMap && mapCaptureState.value === 'capturing' && mapCapturePromise !== null) {
			await mapCapturePromise
		}
		const data = buildExportData()
		const chosen = { ...options }

		if (format.value === 'markdown') {
			const md = buildTripMarkdown(data, chosen)
			downloadTextFile(md, exportFilename(props.trip.name, 'md', 'trip'), 'text/markdown;charset=utf-8')
			showSuccess(t('tripbook', 'Markdown exported'))
			open.value = false
			return
		}

		if (format.value === 'html') {
			let resolved = new Map<string, string>()
			let omittedNote: string | null = null
			if (chosen.embedPhotosInHtml && chosen.photoMode !== 'none') {
				const plan = planTripExportPhotos(data, chosen)
				resolved = await resolveImageDataUris(plan.entries, 760, 0.76)
				const failedCount = Math.max(0, plan.entries.length - resolved.size)
				omittedNote = buildOmittedNotice(failedCount, plan.cappedCount)
			}
			const html = buildTripStandaloneHtml(data, chosen, resolved, undefined, omittedNote)
			downloadTextFile(html, exportFilename(props.trip.name, 'html', 'trip'), 'text/html;charset=utf-8')
			if (omittedNote !== null) {
				showInfo(`${t('tripbook', 'Offline HTML dossier exported')} — ${omittedNote}`)
			} else {
				showSuccess(t('tripbook', 'Offline HTML dossier exported'))
			}
			open.value = false
			return
		}

		// PDF / Print dossier: close dialog first so no modal backdrop sits on body during print.
		const bodyHtml = buildTripDossierBodyHtml(data, chosen)
		open.value = false
		await nextTick()
		await printHtmlDossier(bodyHtml, props.trip.name)
	} catch (error) {
		reportError(t('tripbook', 'Could not export the trip'), error)
	} finally {
		exporting.value = false
	}
}
</script>

<template>
	<NcDialog
		v-model:open="open"
		size="normal"
		dialogClasses="trip-export-dialog"
		:name="t('tripbook', 'Export trip dossier')"
		:buttons="buttons"
		:closeOnClickOutside="!exporting">
		<div class="trip-export">
			<div v-if="loading" class="trip-export__loading">
				<NcLoadingIcon :size="24" />
				<span>{{ t('tripbook', 'Loading trip sections…') }}</span>
			</div>
			<template v-else>
				<fieldset class="trip-export__group">
					<legend class="trip-export__legend">
						{{ t('tripbook', 'Format') }}
					</legend>
					<div class="trip-export__formats">
						<div v-for="choice in formatChoices" :key="choice.value" class="trip-export__format">
							<NcCheckboxRadioSwitch
								v-model="format"
								:value="choice.value"
								name="trip-export-format"
								type="radio"
								:disabled="exporting">
								{{ choice.label }}
							</NcCheckboxRadioSwitch>
							<p class="trip-export__hint">
								{{ choice.description }}
							</p>
						</div>
					</div>
				</fieldset>

				<fieldset class="trip-export__group">
					<legend class="trip-export__legend">
						{{ t('tripbook', 'Sections to include') }}
					</legend>
					<div class="trip-export__sections">
						<NcCheckboxRadioSwitch v-model="options.includeSummary" :disabled="exporting">
							{{ t('tripbook', 'Cover, summary & trip notes') }}
						</NcCheckboxRadioSwitch>
						<div v-if="isVisualFormat && mapAvailable" class="trip-export__map-row">
							<NcCheckboxRadioSwitch
								v-model="options.includeMap"
								:disabled="exporting">
								{{ mapCaptureState === 'capturing'
									? t('tripbook', 'Route map (preparing…)')
									: t('tripbook', 'Route map') }}
							</NcCheckboxRadioSwitch>
							<NcNoteCard
								v-if="options.includeMap && mapCaptureState === 'failed'"
								type="warning"
								class="trip-export__map-warning">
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
							v-if="bookings.length > 0"
							v-model="options.includeBookings"
							:disabled="exporting">
							{{ t('tripbook', 'Bookings ({count})', { count: bookings.length }) }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							v-if="hasExpensesData"
							v-model="options.includeExpenses"
							:disabled="exporting">
							{{ expenses.length > 0
								? t('tripbook', 'Expenses & budget ({count})', { count: expenses.length })
								: t('tripbook', 'Budget') }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							v-if="checklist.length > 0"
							v-model="options.includeChecklist"
							:disabled="exporting">
							{{ t('tripbook', 'Checklist ({count})', { count: checklist.length }) }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							v-if="days.length > 0"
							v-model="options.includeItinerary"
							:disabled="exporting">
							{{ t('tripbook', 'Day-by-day itinerary ({stops})', { stops: n('tripbook', '%n stop', '%n stops', stops.length) }) }}
						</NcCheckboxRadioSwitch>
					</div>
				</fieldset>

				<fieldset v-if="isVisualFormat && hasVisiblePhotos" class="trip-export__group">
					<legend class="trip-export__legend">
						{{ t('tripbook', 'Photos') }}
					</legend>
					<div class="trip-export__sections">
						<NcCheckboxRadioSwitch
							v-for="mode in photoModes"
							:key="mode.value"
							v-model="options.photoMode"
							:value="mode.value"
							name="trip-export-photos"
							type="radio"
							:disabled="exporting">
							{{ mode.label }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							v-if="format === 'html' && options.photoMode !== 'none'"
							v-model="options.embedPhotosInHtml"
							:disabled="exporting">
							{{ t('tripbook', 'Embed thumbnails inside HTML (works completely offline)') }}
						</NcCheckboxRadioSwitch>
					</div>
				</fieldset>

				<NcNoteCard v-if="format === 'pdf'" type="info">
					{{ t('tripbook', 'Choose "Save as PDF" in your browser print dialog. Confirmation codes, addresses and map links remain selectable and clickable.') }}
				</NcNoteCard>
			</template>
		</div>
	</NcDialog>
</template>

<style scoped lang="scss">
.trip-export {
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
	&__sections {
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
.trip-export-dialog {
	.dialog__actions {
		flex-wrap: wrap;
		gap: calc(var(--default-grid-baseline) * 2);

		.button-vue {
			flex-shrink: 0;
		}
	}
}
</style>
