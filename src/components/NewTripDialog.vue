<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Album } from '../api/albums.ts'
import type { ImmichAlbum, TripPhotoSource } from '../api/types.ts'
import type { PickedFolder } from '../utils/pickFolder.ts'

import { showInfo, showSuccess } from '@nextcloud/dialogs'
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import FolderIcon from 'vue-material-design-icons/FolderOutline.vue'
import { albumFileIds, listAlbums } from '../api/albums.ts'
import { getImmichStatus, listImmichAlbums } from '../api/immich.ts'
import { MAX_IMPORT_FILES } from '../api/trips.ts'
import { useEscapeToClose } from '../composables/useEscapeToClose.ts'
import { n, t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { reportError } from '../reportError.ts'
import { RouteName } from '../routeNames.ts'
import { useSettingsStore } from '../stores/settings.ts'
import { useTripsStore } from '../stores/trips.ts'
import { pickFolder } from '../utils/pickFolder.ts'

type SourceKind = 'album' | 'folder' | 'immich-album' | 'immich-dates' | 'manual'

const open = defineModel<boolean>('open', { required: true })
useEscapeToClose(open)

const MAX_NAME_LENGTH = 255

const router = useRouter()
const trips = useTripsStore()
const { photosEnabled, immichConfigured } = useSettingsStore().config

const name = ref('')
const lastSuggestedName = ref('')
const startDate = ref('')
const endDate = ref('')
const kind = ref<SourceKind>(photosEnabled ? 'album' : 'folder')
const albums = ref<Album[]>([])
const album = ref<Album | null>(null)
const folder = ref<PickedFolder | null>(null)
const immichConnected = ref(false)
const immichAlbums = ref<ImmichAlbum[]>([])
const immichAlbum = ref<ImmichAlbum | null>(null)
const immichFrom = ref('')
const immichTo = ref('')
const creating = ref(false)

/** NcSelect shows the `label` of an option. */
const albumOptions = computed(() => albums.value.map((option) => ({
	...option,
	label: n('tripbook', '{name} ({count} photo)', '{name} ({count} photos)', option.count, { name: option.name, count: option.count }),
})))

const immichAlbumOptions = computed(() => immichAlbums.value.map((option) => ({
	...option,
	label: n('tripbook', '{name} ({count} photo)', '{name} ({count} photos)', option.assetCount, { name: option.name, count: option.assetCount }),
})))

const albumTooLarge = computed(() => kind.value === 'album' && (album.value?.count ?? 0) > MAX_IMPORT_FILES)
const immichAlbumTooLarge = computed(() => kind.value === 'immich-album' && (immichAlbum.value?.assetCount ?? 0) > MAX_IMPORT_FILES)
const invalidDates = computed(() => startDate.value !== '' && endDate.value !== '' && endDate.value < startDate.value)
const invalidImmichDates = computed(() => immichFrom.value !== '' && immichTo.value !== '' && immichTo.value < immichFrom.value)
const hasSource = computed(() => {
	if (kind.value === 'manual') {
		return true
	}
	if (kind.value === 'album') {
		return album.value !== null && !albumTooLarge.value
	}
	if (kind.value === 'folder') {
		return folder.value !== null
	}
	if (kind.value === 'immich-album') {
		return immichAlbum.value !== null && !immichAlbumTooLarge.value
	}
	return immichFrom.value !== '' && immichTo.value !== '' && !invalidImmichDates.value
})

const progressLabel = computed(() => kind.value === 'manual'
	? t('tripbook', 'Creating trip…')
	: t('tripbook', 'Importing photos…'))

const buttons = computed(() => [
	{ label: t('tripbook', 'Cancel'), disabled: creating.value },
	{
		label: creating.value ? progressLabel.value : t('tripbook', 'Create trip'),
		type: 'submit' as const,
		variant: 'primary' as const,
		disabled: name.value.trim() === '' || !hasSource.value || invalidDates.value || creating.value,
	},
])

function folderName(path: string): string {
	return path.split('/').filter((segment) => segment !== '').at(-1) ?? ''
}

function applySuggestedName(suggestion: string): void {
	const next = suggestion.trim().slice(0, MAX_NAME_LENGTH)
	if (next === '') {
		return
	}
	if (name.value.trim() === '' || name.value === lastSuggestedName.value) {
		name.value = next
		lastSuggestedName.value = next
	}
}

watch(album, (chosen) => {
	if (chosen !== null) {
		applySuggestedName(chosen.name)
	}
})

watch(folder, (chosen) => {
	if (chosen !== null) {
		applySuggestedName(folderName(chosen.path))
	}
})

watch(immichAlbum, (chosen) => {
	if (chosen !== null) {
		applySuggestedName(chosen.name)
	}
})

watch(kind, (nextKind) => {
	if (nextKind === 'album' && album.value !== null) {
		applySuggestedName(album.value.name)
	} else if (nextKind === 'folder' && folder.value !== null) {
		applySuggestedName(folderName(folder.value.path))
	} else if (nextKind === 'immich-album' && immichAlbum.value !== null) {
		applySuggestedName(immichAlbum.value.name)
	} else if (nextKind === 'immich-dates') {
		if (immichFrom.value === '' && startDate.value !== '') {
			immichFrom.value = startDate.value
		}
		if (immichTo.value === '' && endDate.value !== '') {
			immichTo.value = endDate.value
		}
	}
})

onMounted(async () => {
	if (photosEnabled) {
		try {
			albums.value = await listAlbums()
		} catch (error) {
			reportError(t('tripbook', 'Could not load your albums'), error)
		}
	}
	if (immichConfigured) {
		try {
			const status = await getImmichStatus()
			immichConnected.value = status.connected
			if (status.connected) {
				immichAlbums.value = await listImmichAlbums()
			}
		} catch (error) {
			reportError(t('tripbook', 'Could not load Immich albums'), error)
		}
	}
})

async function chooseFolder(): Promise<void> {
	try {
		folder.value = await pickFolder(t('tripbook', 'Choose the folder of the trip')) ?? folder.value
	} catch (error) {
		reportError(t('tripbook', 'Could not open the folder picker'), error)
	}
}

async function photoSource(): Promise<TripPhotoSource> {
	if (kind.value === 'folder') {
		return { folderId: folder.value!.id }
	}
	if (kind.value === 'immich-album') {
		return { immichAlbumId: immichAlbum.value!.id }
	}
	if (kind.value === 'immich-dates') {
		return { immichFrom: immichFrom.value, immichTo: immichTo.value }
	}
	return { fileIds: await albumFileIds(album.value!.name), album: album.value!.name }
}

function plannedDates(): { startDate?: string, endDate?: string } | undefined {
	const dates: { startDate?: string, endDate?: string } = {}
	if (startDate.value !== '') {
		dates.startDate = startDate.value
	}
	if (endDate.value !== '') {
		dates.endDate = endDate.value
	}
	return Object.keys(dates).length === 0 ? undefined : dates
}

async function create(): Promise<void> {
	if (invalidDates.value) {
		return
	}
	creating.value = true
	try {
		const dates = plannedDates()
		if (kind.value === 'manual') {
			const id = await trips.createEmpty(name.value.trim(), dates)
			open.value = false
			await router.push({ name: RouteName.Trip, params: { tripId: id } })
			return
		}
		const created = await trips.create(name.value.trim(), await photoSource(), dates)
		showSuccess(n('tripbook', 'Added %n photo', 'Added %n photos', created.added))
		if (created.skipped > 0) {
			showInfo(n('tripbook', '%n file skipped (not an image or not readable)', '%n files skipped (not images or not readable)', created.skipped))
		}
		open.value = false
		await router.push({ name: RouteName.Trip, params: { tripId: created.id } })
	} catch (error) {
		reportError(t('tripbook', 'Could not create the trip'), error)
	} finally {
		creating.value = false
	}
}
</script>

<template>
	<NcDialog
		v-model:open="open"
		:name="t('tripbook', 'New trip')"
		isForm
		:noClose="creating"
		:closeOnClickOutside="!creating"
		:buttons="buttons"
		@submit="create">
		<div class="new-trip">
			<NcTextField
				v-model="name"
				:label="t('tripbook', 'Name')"
				:maxlength="MAX_NAME_LENGTH"
				required />
			<div class="new-trip__dates">
				<label class="new-trip__date">
					<span>{{ t('tripbook', 'Start date (optional)') }}</span>
					<input v-model="startDate" type="date">
				</label>
				<label class="new-trip__date">
					<span>{{ t('tripbook', 'End date (optional)') }}</span>
					<input v-model="endDate" type="date" :min="startDate || undefined">
				</label>
			</div>
			<p v-if="invalidDates" class="new-trip__error" role="alert">
				{{ t('tripbook', 'End date cannot be before start date.') }}
			</p>
			<fieldset class="new-trip__source">
				<legend>{{ t('tripbook', 'Photos') }}</legend>
				<NcCheckboxRadioSwitch
					v-if="photosEnabled"
					v-model="kind"
					type="radio"
					name="trip-source"
					value="album">
					{{ t('tripbook', 'Album') }}
				</NcCheckboxRadioSwitch>
				<NcSelect
					v-if="kind === 'album'"
					v-model="album"
					:options="albumOptions"
					:inputLabel="t('tripbook', 'Album')"
					:placeholder="albums.length === 0 ? t('tripbook', 'You have no albums in Photos') : t('tripbook', 'Choose an album')"
					:clearable="false" />
				<p v-if="albumTooLarge" class="new-trip__error">
					{{ t('tripbook', 'A trip takes at most {max} photos: choose a smaller album.', { max: MAX_IMPORT_FILES }) }}
				</p>
				<NcCheckboxRadioSwitch
					v-model="kind"
					type="radio"
					name="trip-source"
					value="folder">
					{{ t('tripbook', 'Folder') }}
				</NcCheckboxRadioSwitch>
				<div v-if="kind === 'folder'" class="new-trip__folder">
					<NcButton @click="chooseFolder">
						<template #icon>
							<FolderIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Choose folder') }}
					</NcButton>
					<span v-if="folder" class="new-trip__folder-path">{{ folder.path }}</span>
				</div>
				<NcCheckboxRadioSwitch
					v-if="immichConnected"
					v-model="kind"
					type="radio"
					name="trip-source"
					value="immich-album">
					{{ t('tripbook', 'Immich album') }}
				</NcCheckboxRadioSwitch>
				<NcSelect
					v-if="kind === 'immich-album'"
					v-model="immichAlbum"
					:options="immichAlbumOptions"
					:inputLabel="t('tripbook', 'Immich album')"
					:placeholder="immichAlbums.length === 0 ? t('tripbook', 'You have no albums in Immich') : t('tripbook', 'Choose an Immich album')"
					:clearable="false" />
				<p v-if="immichAlbumTooLarge" class="new-trip__error">
					{{ t('tripbook', 'A trip takes at most {max} photos: choose a smaller album.', { max: MAX_IMPORT_FILES }) }}
				</p>
				<NcCheckboxRadioSwitch
					v-if="immichConnected"
					v-model="kind"
					type="radio"
					name="trip-source"
					value="immich-dates">
					{{ t('tripbook', 'Immich date range') }}
				</NcCheckboxRadioSwitch>
				<div v-if="kind === 'immich-dates'" class="new-trip__dates">
					<label class="new-trip__date">
						<span>{{ t('tripbook', 'From date') }}</span>
						<input v-model="immichFrom" type="date">
					</label>
					<label class="new-trip__date">
						<span>{{ t('tripbook', 'To date') }}</span>
						<input v-model="immichTo" type="date" :min="immichFrom || undefined">
					</label>
				</div>
				<p v-if="kind === 'immich-dates' && invalidImmichDates" class="new-trip__error" role="alert">
					{{ t('tripbook', 'End date cannot be before start date.') }}
				</p>
				<NcCheckboxRadioSwitch
					v-model="kind"
					type="radio"
					name="trip-source"
					value="manual">
					{{ t('tripbook', 'Empty itinerary (add stops and places next)') }}
				</NcCheckboxRadioSwitch>
				<NcNoteCard
					v-if="kind === 'album' || kind === 'folder' || kind === 'immich-album'"
					type="info">
					{{ t('tripbook', 'Linking an album or folder keeps both sides in sync when you upload or add photos, or click “Sync album” — without duplicating or deleting photos.') }}
				</NcNoteCard>
			</fieldset>
			<div
				v-if="creating"
				class="new-trip__progress"
				role="status"
				aria-live="polite">
				<NcLoadingIcon :size="ICON_SIZE" />
				<span>{{ progressLabel }}</span>
			</div>
		</div>
	</NcDialog>
</template>

<style scoped lang="scss">
.new-trip {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 4);
	padding-bottom: calc(var(--default-grid-baseline) * 2);

	&__dates {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
		gap: calc(var(--default-grid-baseline) * 3);
	}

	&__date {
		display: flex;
		flex-direction: column;
		gap: var(--default-grid-baseline);

		input {
			width: 100%;
			min-height: var(--default-clickable-area);
			padding: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 2);
			border: 2px solid var(--color-border-maxcontrast);
			border-radius: var(--border-radius-element);
			background: var(--color-main-background);
			color: var(--color-main-text);
		}
	}

	&__source {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__folder {
		display: flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__error {
		color: var(--color-error-text);
	}

	&__folder-path {
		overflow-wrap: anywhere;
		color: var(--color-text-maxcontrast);
	}

	&__progress {
		display: flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
		color: var(--color-text-maxcontrast);
	}
}
</style>
