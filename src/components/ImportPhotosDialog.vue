<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Album } from '../api/albums.ts'
import type { ImmichAlbum, TripPhotoSource } from '../api/types.ts'
import type { PickedFolder } from '../utils/pickFolder.ts'

import { computed, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import FolderIcon from 'vue-material-design-icons/FolderOutline.vue'
import { albumFileIds, listAlbums } from '../api/albums.ts'
import { getImmichStatus, listImmichAlbums } from '../api/immich.ts'
import { MAX_IMPORT_FILES } from '../api/trips.ts'
import { useEscapeToClose } from '../composables/useEscapeToClose.ts'
import { n, t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { reportError } from '../reportError.ts'
import { useSettingsStore } from '../stores/settings.ts'
import { pickFolder } from '../utils/pickFolder.ts'

const open = defineModel<boolean>('open', { required: true })

const props = defineProps<{
	importing?: boolean
	defaultStartDate?: string | null
	defaultEndDate?: string | null
}>()

const emit = defineEmits<{
	import: [source: TripPhotoSource]
}>()

useEscapeToClose(open)

const { photosEnabled, immichConfigured } = useSettingsStore().config

type ImportKind = 'album' | 'folder' | 'immich-album' | 'immich-dates'
const kind = ref<ImportKind>(photosEnabled ? 'album' : 'folder')
const albums = ref<Album[]>([])
const album = ref<Album | null>(null)
const folder = ref<PickedFolder | null>(null)
const immichConnected = ref(false)
const immichAlbums = ref<ImmichAlbum[]>([])
const immichAlbum = ref<ImmichAlbum | null>(null)
const immichFrom = ref('')
const immichTo = ref('')
const preparing = ref(false)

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
const invalidImmichDates = computed(() => immichFrom.value !== '' && immichTo.value !== '' && immichTo.value < immichFrom.value)
const valid = computed(() => {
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

const busy = computed(() => Boolean(props.importing) || preparing.value)

const buttons = computed(() => [
	{ label: t('tripbook', 'Cancel'), disabled: busy.value },
	{
		label: busy.value ? t('tripbook', 'Importing photos…') : t('tripbook', 'Add photos'),
		type: 'submit' as const,
		variant: 'primary' as const,
		disabled: !valid.value || busy.value,
	},
])

watch(open, async (isOpen) => {
	if (!isOpen) {
		return
	}
	album.value = null
	folder.value = null
	immichAlbum.value = null
	immichFrom.value = props.defaultStartDate ?? ''
	immichTo.value = props.defaultEndDate ?? ''
	if (photosEnabled && albums.value.length === 0) {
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
			if (status.connected && immichAlbums.value.length === 0) {
				immichAlbums.value = await listImmichAlbums()
			}
		} catch (error) {
			reportError(t('tripbook', 'Could not load Immich albums'), error)
		}
	}
}, { immediate: true })

async function chooseFolder(): Promise<void> {
	try {
		folder.value = await pickFolder(t('tripbook', 'Choose the folder of the trip')) ?? folder.value
	} catch (error) {
		reportError(t('tripbook', 'Could not open the folder picker'), error)
	}
}

async function submit(): Promise<void> {
	if (!valid.value) {
		return
	}
	preparing.value = true
	try {
		let source: TripPhotoSource
		if (kind.value === 'folder') {
			source = { folderId: folder.value!.id }
		} else if (kind.value === 'immich-album') {
			source = { immichAlbumId: immichAlbum.value!.id }
		} else if (kind.value === 'immich-dates') {
			source = { immichFrom: immichFrom.value, immichTo: immichTo.value }
		} else {
			source = { fileIds: await albumFileIds(album.value!.name), album: album.value!.name }
		}
		emit('import', source)
	} catch (error) {
		reportError(t('tripbook', 'Could not read the album'), error)
	} finally {
		preparing.value = false
	}
}
</script>

<template>
	<NcDialog
		v-model:open="open"
		:name="t('tripbook', 'Add photos')"
		isForm
		:noClose="busy"
		:closeOnClickOutside="!busy"
		:buttons="buttons"
		@submit="submit">
		<div class="import-photos">
			<NcCheckboxRadioSwitch
				v-if="photosEnabled"
				v-model="kind"
				type="radio"
				name="import-source"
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
			<p v-if="albumTooLarge" class="import-photos__error">
				{{ t('tripbook', 'A trip takes at most {max} photos: choose a smaller album.', { max: MAX_IMPORT_FILES }) }}
			</p>
			<NcCheckboxRadioSwitch
				v-model="kind"
				type="radio"
				name="import-source"
				value="folder">
				{{ t('tripbook', 'Folder') }}
			</NcCheckboxRadioSwitch>
			<div v-if="kind === 'folder'" class="import-photos__folder">
				<NcButton @click="chooseFolder">
					<template #icon>
						<FolderIcon :size="ICON_SIZE" />
					</template>
					{{ t('tripbook', 'Choose folder') }}
				</NcButton>
				<span v-if="folder" class="import-photos__folder-path">{{ folder.path }}</span>
			</div>
			<NcCheckboxRadioSwitch
				v-if="immichConnected"
				v-model="kind"
				type="radio"
				name="import-source"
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
			<p v-if="immichAlbumTooLarge" class="import-photos__error">
				{{ t('tripbook', 'A trip takes at most {max} photos: choose a smaller album.', { max: MAX_IMPORT_FILES }) }}
			</p>
			<NcCheckboxRadioSwitch
				v-if="immichConnected"
				v-model="kind"
				type="radio"
				name="import-source"
				value="immich-dates">
				{{ t('tripbook', 'Immich date range') }}
			</NcCheckboxRadioSwitch>
			<div v-if="kind === 'immich-dates'" class="import-photos__dates">
				<label class="import-photos__date">
					<span>{{ t('tripbook', 'From date') }}</span>
					<input v-model="immichFrom" type="date">
				</label>
				<label class="import-photos__date">
					<span>{{ t('tripbook', 'To date') }}</span>
					<input v-model="immichTo" type="date" :min="immichFrom || undefined">
				</label>
			</div>
			<p v-if="kind === 'immich-dates' && invalidImmichDates" class="import-photos__error" role="alert">
				{{ t('tripbook', 'End date cannot be before start date.') }}
			</p>
			<NcNoteCard
				v-if="kind === 'album' || kind === 'folder' || kind === 'immich-album'"
				type="info">
				{{ t('tripbook', 'Linking an album or folder keeps both sides in sync when you upload or add photos, or click “Sync album” — without duplicating or deleting photos.') }}
			</NcNoteCard>
			<div
				v-if="busy"
				class="import-photos__progress"
				role="status"
				aria-live="polite">
				<NcLoadingIcon :size="ICON_SIZE" />
				<span>{{ t('tripbook', 'Importing photos…') }}</span>
			</div>
		</div>
	</NcDialog>
</template>

<style scoped lang="scss">
.import-photos {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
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

	&__folder {
		display: flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__folder-path {
		overflow: hidden;
		text-overflow: ellipsis;
		color: var(--color-text-maxcontrast);
	}

	&__error {
		margin: 0;
		color: var(--color-error-text);
	}

	&__progress {
		display: flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
		color: var(--color-text-maxcontrast);
	}
}
</style>
