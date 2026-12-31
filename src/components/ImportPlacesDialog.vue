<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { CategoryKey, PlaceImportCandidate, PlaceImportPreview, PlaceStatus } from '../api/types.ts'

import { showSuccess, showWarning } from '@nextcloud/dialogs'
import { computed, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import FileImportIcon from 'vue-material-design-icons/FileImportOutline.vue'
import { importPlaces, previewPlaceImport } from '../api/places.ts'
import { BUILT_IN_CATEGORIES } from '../api/types.ts'
import { useEscapeToClose } from '../composables/useEscapeToClose.ts'
import { n, t } from '../l10n.ts'
import { logger } from '../logger.ts'
import { categoryLook } from '../models/category.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { importProblem, reportError } from '../reportError.ts'
import { useCategoriesStore } from '../stores/categories.ts'
import { useCollectionsStore } from '../stores/collections.ts'
import { readTextFile } from '../utils/readTextFile.ts'

const open = defineModel<boolean>('open', { required: true })

const props = defineProps<{
	defaultCollectionId?: string | null
}>()

const emit = defineEmits<{
	imported: [created: number]
}>()

const MAX_BYTES = 5 * 1024 * 1024
const MAX_ARCHIVE_BYTES = 10 * 1024 * 1024

useEscapeToClose(open)

const categoriesStore = useCategoriesStore()
const collectionsStore = useCollectionsStore()

const fileInput = ref<HTMLInputElement | null>(null)
const fileName = ref('')
const parsing = ref(false)
const importing = ref(false)
const parseError = ref<string | null>(null)
const preview = ref<PlaceImportPreview | null>(null)
const selectedIndices = ref<Set<number>>(new Set())

const defaultStatus = ref<PlaceStatus>('planned')
const defaultCategory = ref<CategoryKey>('general')
const selectedCollectionId = ref<string | null>(props.defaultCollectionId ?? null)
const extraTagsInput = ref('')

watch(open, (isOpen) => {
	if (isOpen) {
		reset()
	}
})

function reset(): void {
	fileName.value = ''
	parsing.value = false
	importing.value = false
	parseError.value = null
	preview.value = null
	selectedIndices.value = new Set()
	defaultStatus.value = 'planned'
	defaultCategory.value = 'general'
	selectedCollectionId.value = props.defaultCollectionId ?? null
	extraTagsInput.value = ''
}

const statusOptions = computed(() => [
	{ value: 'planned' as PlaceStatus, label: t('tripbook', 'Planned') },
	{ value: 'visited' as PlaceStatus, label: t('tripbook', 'Visited') },
])

const selectedStatusOption = computed({
	get: () => statusOptions.value.find((o) => o.value === defaultStatus.value) ?? statusOptions.value[0],
	set: (opt) => {
		if (opt) {
			defaultStatus.value = opt.value
		}
	},
})

const categoryOptions = computed(() => [
	...BUILT_IN_CATEGORIES.map((id) => ({ value: id as CategoryKey, label: categoryLook(id).label })),
	...categoriesStore.sorted.map((c) => ({ value: c.id as CategoryKey, label: c.name })),
])

const selectedCategoryOption = computed({
	get: () => categoryOptions.value.find((o) => o.value === defaultCategory.value) ?? categoryOptions.value[0],
	set: (opt) => {
		if (opt) {
			defaultCategory.value = opt.value
		}
	},
})

const collectionOptions = computed(() => [
	{ value: null as string | null, label: t('tripbook', 'None') },
	...collectionsStore.sorted.map((c) => ({ value: c.id as string | null, label: c.name })),
])

const selectedCollectionOption = computed({
	get: () => collectionOptions.value.find((o) => o.value === selectedCollectionId.value) ?? collectionOptions.value[0],
	set: (opt) => {
		selectedCollectionId.value = opt?.value ?? null
	},
})

const selectedCount = computed(() => selectedIndices.value.size)
const withoutCoordinates = computed(() => preview.value?.places.filter((candidate) => candidate.latitude === null).length ?? 0)

const formatLabel = computed(() => {
	switch (preview.value?.format) {
		case 'geojson': return 'GeoJSON'
		case 'kml': return 'KML'
		case 'kmz': return 'KMZ'
		case 'gpx': return 'GPX'
		case 'csv': return 'CSV'
		case 'takeout': return 'Google Takeout'
		default: return ''
	}
})

function isArchiveFile(name: string): boolean {
	const lower = name.toLowerCase()
	return lower.endsWith('.zip') || lower.endsWith('.kmz')
}

function arrayBufferToBase64(buffer: ArrayBuffer): string {
	const bytes = new Uint8Array(buffer)
	const chunks: string[] = []
	const chunkSize = 0x8000
	for (let i = 0; i < bytes.length; i += chunkSize) {
		chunks.push(String.fromCharCode(...bytes.subarray(i, i + chunkSize)))
	}
	return btoa(chunks.join(''))
}

function triggerFilePick(): void {
	fileInput.value?.click()
}

async function onFileSelected(event: Event): Promise<void> {
	const input = event.target as HTMLInputElement
	const file = input.files?.[0]
	input.value = ''
	if (!file) {
		return
	}
	await handleFile(file)
}

async function handleFile(file: File): Promise<void> {
	parseError.value = null
	preview.value = null
	selectedIndices.value = new Set()
	fileName.value = file.name

	const archive = isArchiveFile(file.name)
	if (archive && file.size > MAX_ARCHIVE_BYTES) {
		parseError.value = t('tripbook', 'The archive is larger than 10 MB.')
		return
	}
	if (!archive && file.size > MAX_BYTES) {
		parseError.value = t('tripbook', 'The file is larger than 5 MB.')
		return
	}

	parsing.value = true
	try {
		const result = archive
			? await previewPlaceImport(arrayBufferToBase64(await file.arrayBuffer()), file.name, 'base64')
			: await previewPlaceImport(await readTextFile(file), file.name)
		preview.value = result
		const initial = new Set<number>()
		result.places.forEach((candidate, idx) => {
			if (!candidate.duplicate) {
				initial.add(idx)
			}
		})
		selectedIndices.value = initial
	} catch (error) {
		parseError.value = importProblem(error, t('tripbook', 'Could not read places from this file. Check that it is a valid Google Takeout ZIP, GeoJSON, KML, KMZ, GPX or CSV file.'))
		logger.error('Could not preview the file to import', { error })
	} finally {
		parsing.value = false
	}
}

function toggleIndex(index: number, checked: boolean): void {
	const next = new Set(selectedIndices.value)
	if (checked) {
		next.add(index)
	} else {
		next.delete(index)
	}
	selectedIndices.value = next
}

function selectAll(): void {
	if (!preview.value) {
		return
	}
	selectedIndices.value = new Set(preview.value.places.map((_, idx) => idx))
}

function skipDuplicates(): void {
	if (!preview.value) {
		return
	}
	const next = new Set<number>()
	preview.value.places.forEach((candidate, idx) => {
		if (!candidate.duplicate) {
			next.add(idx)
		}
	})
	selectedIndices.value = next
}

function selectNone(): void {
	selectedIndices.value = new Set()
}

function placeMeta(candidate: PlaceImportCandidate): string {
	if (candidate.locationText) {
		return candidate.locationText
	}
	if (candidate.latitude !== null && candidate.longitude !== null) {
		return `${candidate.latitude.toFixed(4)}, ${candidate.longitude.toFixed(4)}`
	}
	return ''
}

function parsedExtraTags(): string[] {
	return extraTagsInput.value
		.split(',')
		.map((s) => s.trim())
		.filter((s) => s !== '')
}

async function submitImport(): Promise<void> {
	if (!preview.value || selectedIndices.value.size === 0 || importing.value) {
		return
	}
	importing.value = true
	try {
		const chosen = preview.value.places
			.filter((_, idx) => selectedIndices.value.has(idx))
			.map((candidate) => ({
				name: candidate.name,
				description: candidate.description,
				latitude: candidate.latitude,
				longitude: candidate.longitude,
				locationText: candidate.locationText,
				category: candidate.category,
				status: candidate.status,
				rating: candidate.rating,
				link: candidate.link,
				tags: candidate.tags,
			}))
		const result = await importPlaces({
			places: chosen,
			status: defaultStatus.value,
			category: defaultCategory.value,
			collectionId: selectedCollectionId.value,
			tags: parsedExtraTags(),
		})
		if (result.collectionFailed > 0) {
			showWarning(n(
				'tripbook',
				'Imported {created} places, but %n could not be added to the selected collection.',
				'Imported {created} places, but %n could not be added to the selected collection.',
				result.collectionFailed,
				{ created: result.created },
			))
		} else {
			showSuccess(n('tripbook', 'Imported %n place', 'Imported %n places', result.created))
		}
		emit('imported', result.created)
		open.value = false
	} catch (error) {
		reportError(t('tripbook', 'Could not import places'), error)
	} finally {
		importing.value = false
	}
}
</script>

<template>
	<NcDialog
		:open="open"
		:name="t('tripbook', 'Import places')"
		size="large"
		@update:open="open = $event">
		<div class="import-places">
			<div class="import-places__picker">
				<p class="import-places__hint">
					{{ t('tripbook', 'Import saved pins from Google Maps Takeout (ZIP, JSON or CSV), KML, KMZ, GPX or GeoJSON files (up to 500 places).') }}
				</p>
				<div class="import-places__file-row">
					<input
						ref="fileInput"
						class="import-places__file-input"
						type="file"
						accept=".zip,.kmz,.json,.geojson,.kml,.gpx,.csv,application/zip,application/vnd.google-earth.kmz,application/geo+json,application/json,application/vnd.google-earth.kml+xml,application/gpx+xml,text/csv"
						@change="onFileSelected">
					<NcButton variant="secondary" :disabled="parsing || importing" @click="triggerFilePick">
						<template #icon>
							<FileImportIcon :size="ICON_SIZE" />
						</template>
						{{ fileName ? t('tripbook', 'Choose another file') : t('tripbook', 'Choose file') }}
					</NcButton>
					<span v-if="fileName" class="import-places__filename">{{ fileName }}</span>
					<NcLoadingIcon v-if="parsing" :size="ICON_SIZE" />
				</div>
			</div>

			<NcNoteCard v-if="parseError" type="error">
				{{ parseError }}
			</NcNoteCard>

			<template v-if="preview">
				<div class="import-places__summary">
					<span class="import-places__badge">{{ formatLabel }}</span>
					<span>
						{{ n('tripbook', '%n place found', '%n places found', preview.total) }}
					</span>
					<span v-if="preview.duplicateCount > 0" class="import-places__dup-summary">
						{{ n('tripbook', '%n probable duplicate skipped by default', '%n probable duplicates skipped by default', preview.duplicateCount) }}
					</span>
					<span v-if="preview.skippedInvalid > 0" class="import-places__invalid-summary">
						{{ n('tripbook', '%n invalid entry omitted', '%n invalid entries omitted', preview.skippedInvalid) }}
					</span>
				</div>

				<NcNoteCard v-if="preview.skippedFiles.length > 0" type="warning">
					{{ n('tripbook', 'Could not read %n file of the archive: {files}', 'Could not read %n files of the archive: {files}', preview.skippedFiles.length, { files: preview.skippedFiles.join(', ') }) }}
				</NcNoteCard>

				<div class="import-places__options">
					<div class="import-places__option">
						<NcSelect
							v-model="selectedStatusOption"
							:inputLabel="t('tripbook', 'Default status')"
							:options="statusOptions"
							:clearable="false"
							:searchable="false"
							label="label" />
					</div>
					<div class="import-places__option">
						<NcSelect
							v-model="selectedCategoryOption"
							:inputLabel="t('tripbook', 'Default category')"
							:options="categoryOptions"
							:clearable="false"
							label="label" />
					</div>
					<div class="import-places__option">
						<NcSelect
							v-model="selectedCollectionOption"
							:inputLabel="t('tripbook', 'Add to collection')"
							:options="collectionOptions"
							:clearable="false"
							label="label" />
					</div>
					<div class="import-places__option">
						<NcTextField
							v-model="extraTagsInput"
							:label="t('tripbook', 'Extra tags (comma-separated)')"
							:placeholder="t('tripbook', 'e.g. google-maps, summer')" />
					</div>
				</div>

				<p v-if="withoutCoordinates > 0" class="import-places__hint">
					{{ n('tripbook', '%n place has no coordinates and will not be on the map until you add them.', '%n places have no coordinates and will not be on the map until you add them.', withoutCoordinates) }}
				</p>

				<div class="import-places__list-header">
					<span class="import-places__selected-count">
						{{ t('tripbook', '{selected} of {total} selected', { selected: selectedCount, total: preview.total }) }}
					</span>
					<div class="import-places__list-actions">
						<NcButton size="small" variant="tertiary" @click="selectAll">
							{{ t('tripbook', 'Select all') }}
						</NcButton>
						<NcButton
							v-if="preview.duplicateCount > 0"
							size="small"
							variant="tertiary"
							@click="skipDuplicates">
							{{ t('tripbook', 'Skip duplicates') }}
						</NcButton>
						<NcButton size="small" variant="tertiary" @click="selectNone">
							{{ t('tripbook', 'Select none') }}
						</NcButton>
					</div>
				</div>

				<ul class="import-places__list">
					<li
						v-for="(candidate, idx) in preview.places"
						:key="`${idx}-${candidate.name}`"
						class="import-places__item"
						:class="{ 'import-places__item--duplicate': candidate.duplicate }">
						<NcCheckboxRadioSwitch
							:modelValue="selectedIndices.has(idx)"
							@update:modelValue="toggleIndex(idx, Boolean($event))">
							<span class="import-places__item-main">
								<span class="import-places__item-name">{{ candidate.name }}</span>
								<span v-if="candidate.duplicate" class="import-places__dup-badge">
									{{ t('tripbook', 'Already exists') }}
								</span>
								<span v-if="candidate.latitude === null" class="import-places__no-coordinates">
									{{ t('tripbook', 'No coordinates') }}
								</span>
							</span>
						</NcCheckboxRadioSwitch>
						<div v-if="placeMeta(candidate)" class="import-places__item-meta">
							{{ placeMeta(candidate) }}
						</div>
					</li>
				</ul>
			</template>
		</div>

		<template #actions>
			<NcButton :disabled="importing" @click="open = false">
				{{ t('tripbook', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				:disabled="preview === null || selectedCount === 0 || importing"
				@click="submitImport">
				<template v-if="importing" #icon>
					<NcLoadingIcon :size="ICON_SIZE" />
				</template>
				{{ preview && selectedCount > 0
					? n('tripbook', 'Import %n place', 'Import %n places', selectedCount)
					: t('tripbook', 'Import') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style scoped lang="scss">
.import-places {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding: var(--default-grid-baseline) 0;

	&__hint {
		margin: 0 0 calc(var(--default-grid-baseline) * 2);
		color: var(--color-text-maxcontrast);
	}

	&__file-row {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__file-input {
		display: none;
	}

	&__filename {
		color: var(--color-main-text);
		font-weight: 600;
		overflow-wrap: anywhere;
	}

	&__summary {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
		padding: calc(var(--default-grid-baseline) * 2);
		border-radius: var(--border-radius-large);
		background: var(--color-background-hover);
		font-size: var(--font-size-small);
	}

	&__badge {
		padding: 2px 8px;
		border-radius: var(--border-radius-pill);
		background: var(--color-primary-element-light);
		color: var(--color-primary-element-light-text);
		font-weight: 600;
	}

	&__dup-summary {
		color: var(--color-warning-text);
	}

	&__invalid-summary {
		color: var(--color-text-maxcontrast);
	}

	&__options {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
		gap: calc(var(--default-grid-baseline) * 2);
		align-items: end;
	}

	&__option {
		display: flex;
		flex-direction: column;
		gap: var(--default-grid-baseline);

		// NcSelect asks for more width than a column has and would cover the next one.
		:deep(.v-select.select) {
			width: 100%;
			min-width: 0;
		}
	}

	&__list-header {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: var(--default-grid-baseline);
	}

	&__selected-count {
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
		font-weight: 600;
	}

	&__list-actions {
		display: flex;
		flex-wrap: wrap;
		gap: var(--default-grid-baseline);
	}

	&__list {
		display: flex;
		flex-direction: column;
		gap: var(--default-grid-baseline);
		max-height: 280px;
		margin: 0;
		padding: calc(var(--default-grid-baseline) * 1.5);
		overflow-y: auto;
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
		list-style: none;
	}

	&__item {
		padding: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 1.5);
		border-radius: var(--border-radius);

		&:hover {
			background: var(--color-background-hover);
		}

		&--duplicate {
			opacity: 0.78;
		}
	}

	&__item-main {
		display: inline-flex;
		flex-wrap: wrap;
		align-items: center;
		gap: var(--default-grid-baseline);
	}

	&__item-name {
		font-weight: 500;
	}

	&__dup-badge {
		padding: 1px 6px;
		border-radius: var(--border-radius-pill);
		background: var(--color-warning);
		color: var(--color-warning-text);
		font-size: 11px;
		font-weight: 600;
	}

	&__no-coordinates {
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
	}

	&__item-meta {
		margin-inline-start: 28px;
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
		overflow-wrap: anywhere;
	}
}
</style>
