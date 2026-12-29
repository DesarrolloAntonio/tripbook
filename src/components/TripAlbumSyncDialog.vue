<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Album } from '../api/albums.ts'
import type { ImmichAlbum, TripSource } from '../api/types.ts'
import type { PickedFolder } from '../utils/pickFolder.ts'

import { computed, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import FolderIcon from 'vue-material-design-icons/FolderOutline.vue'
import UnlinkIcon from 'vue-material-design-icons/LinkVariantOff.vue'
import SyncIcon from 'vue-material-design-icons/Sync.vue'
import { listAlbums } from '../api/albums.ts'
import { getImmichStatus, listImmichAlbums } from '../api/immich.ts'
import { useEscapeToClose } from '../composables/useEscapeToClose.ts'
import { n, t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { reportError } from '../reportError.ts'
import { useSettingsStore } from '../stores/settings.ts'
import { pickFolder } from '../utils/pickFolder.ts'

const open = defineModel<boolean>('open', { required: true })

const props = defineProps<{
	tripName: string
	source: TripSource | null
	busy?: boolean
}>()

const emit = defineEmits<{
	syncNow: []
	unlink: []
	linkPhotosAlbum: [name: string, createNew: boolean]
	linkFolder: [options: { folderId?: number, createFolderPath?: string }]
	linkImmichAlbum: [options: { albumId?: string, createAlbumName?: string }]
}>()

useEscapeToClose(open)

const { photosEnabled, immichConfigured } = useSettingsStore().config

type TargetKind = 'photos-existing' | 'photos-create' | 'folder-existing' | 'folder-create' | 'immich-existing' | 'immich-create'

const kind = ref<TargetKind>(photosEnabled ? 'photos-create' : 'folder-existing')
const albums = ref<Album[]>([])
const selectedAlbum = ref<Album | null>(null)
const newPhotosAlbumName = ref('')
const folder = ref<PickedFolder | null>(null)
const newFolderPath = ref('')
const immichConnected = ref(false)
const immichAlbums = ref<ImmichAlbum[]>([])
const selectedImmichAlbum = ref<ImmichAlbum | null>(null)
const newImmichAlbumName = ref('')

const albumOptions = computed(() => albums.value.map((option) => ({
	...option,
	label: n('tripbook', '{name} ({count} photo)', '{name} ({count} photos)', option.count, { name: option.name, count: option.count }),
})))

const immichAlbumOptions = computed(() => immichAlbums.value.map((option) => ({
	...option,
	label: n('tripbook', '{name} ({count} photo)', '{name} ({count} photos)', option.assetCount, { name: option.name, count: option.assetCount }),
})))

const currentSourceLabel = computed(() => {
	if (props.source === null) {
		return null
	}
	if (props.source.kind === 'album') {
		return t('tripbook', 'Nextcloud Photos album: {name}', { name: props.source.ref })
	}
	if (props.source.kind === 'folder') {
		return t('tripbook', 'Nextcloud Files folder (#{id})', { id: props.source.ref })
	}
	const matched = immichAlbums.value.find((album) => album.id === props.source?.ref)
	return t('tripbook', 'Immich album: {name}', { name: matched?.name ?? props.source.ref })
})

const valid = computed(() => {
	if (kind.value === 'photos-existing') {
		return selectedAlbum.value !== null
	}
	if (kind.value === 'photos-create') {
		return newPhotosAlbumName.value.trim() !== ''
	}
	if (kind.value === 'folder-existing') {
		return folder.value !== null
	}
	if (kind.value === 'folder-create') {
		return newFolderPath.value.trim() !== ''
	}
	if (kind.value === 'immich-existing') {
		return selectedImmichAlbum.value !== null
	}
	return newImmichAlbumName.value.trim() !== ''
})

const submitLabel = computed(() => {
	if (props.busy) {
		return t('tripbook', 'Syncing…')
	}
	if (kind.value === 'photos-create' || kind.value === 'folder-create' || kind.value === 'immich-create') {
		return t('tripbook', 'Create and sync')
	}
	return t('tripbook', 'Link and sync')
})

const buttons = computed(() => [
	{ label: t('tripbook', 'Close'), disabled: Boolean(props.busy) },
	{
		label: submitLabel.value,
		type: 'submit' as const,
		variant: 'primary' as const,
		disabled: !valid.value || Boolean(props.busy),
	},
])

watch(open, async (isOpen) => {
	if (!isOpen) {
		return
	}
	selectedAlbum.value = null
	folder.value = null
	selectedImmichAlbum.value = null
	newPhotosAlbumName.value = props.tripName
	newFolderPath.value = `Photos/${props.tripName}`
	newImmichAlbumName.value = props.tripName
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
}, { immediate: true })

async function chooseFolder(): Promise<void> {
	try {
		folder.value = await pickFolder(t('tripbook', 'Choose the folder of the trip')) ?? folder.value
	} catch (error) {
		reportError(t('tripbook', 'Could not open the folder picker'), error)
	}
}

function submit(): void {
	if (!valid.value || props.busy) {
		return
	}
	if (kind.value === 'photos-existing' && selectedAlbum.value !== null) {
		emit('linkPhotosAlbum', selectedAlbum.value.name, false)
	} else if (kind.value === 'photos-create') {
		emit('linkPhotosAlbum', newPhotosAlbumName.value.trim(), true)
	} else if (kind.value === 'folder-existing' && folder.value !== null) {
		emit('linkFolder', { folderId: folder.value.id })
	} else if (kind.value === 'folder-create') {
		emit('linkFolder', { createFolderPath: newFolderPath.value.trim() })
	} else if (kind.value === 'immich-existing' && selectedImmichAlbum.value !== null) {
		emit('linkImmichAlbum', { albumId: selectedImmichAlbum.value.id })
	} else if (kind.value === 'immich-create') {
		emit('linkImmichAlbum', { createAlbumName: newImmichAlbumName.value.trim() })
	}
}
</script>

<template>
	<NcDialog
		v-model:open="open"
		:name="t('tripbook', 'Album & sync')"
		isForm
		:noClose="Boolean(props.busy)"
		:closeOnClickOutside="!props.busy"
		:buttons="buttons"
		@submit="submit">
		<div class="album-sync">
			<div v-if="currentSourceLabel" class="album-sync__current">
				<p class="album-sync__current-label">
					<strong>{{ t('tripbook', 'Currently linked') }}:</strong> {{ currentSourceLabel }}
				</p>
				<div class="album-sync__current-actions">
					<NcButton
						type="button"
						size="small"
						variant="primary"
						:disabled="Boolean(props.busy)"
						@click="emit('syncNow')">
						<template #icon>
							<SyncIcon :size="18" />
						</template>
						{{ t('tripbook', 'Sync now') }}
					</NcButton>
					<NcButton
						type="button"
						size="small"
						variant="tertiary"
						:disabled="Boolean(props.busy)"
						@click="emit('unlink')">
						<template #icon>
							<UnlinkIcon :size="18" />
						</template>
						{{ t('tripbook', 'Unlink album') }}
					</NcButton>
				</div>
			</div>

			<p class="album-sync__hint">
				{{ t('tripbook', 'When an album or folder is linked, Tripbook keeps both sides in sync when you upload or add photos, or click “Sync now” — without duplicating or deleting photos.') }}
			</p>

			<fieldset class="album-sync__options">
				<legend>{{ props.source ? t('tripbook', 'Switch linked album or folder') : t('tripbook', 'Link or create an album') }}</legend>

				<template v-if="photosEnabled">
					<NcCheckboxRadioSwitch
						v-model="kind"
						type="radio"
						name="album-sync-kind"
						value="photos-create">
						{{ t('tripbook', 'Create new Nextcloud Photos album') }}
					</NcCheckboxRadioSwitch>
					<NcTextField
						v-if="kind === 'photos-create'"
						v-model="newPhotosAlbumName"
						:label="t('tripbook', 'Album name')"
						labelOutside />

					<NcCheckboxRadioSwitch
						v-model="kind"
						type="radio"
						name="album-sync-kind"
						value="photos-existing">
						{{ t('tripbook', 'Link existing Nextcloud Photos album') }}
					</NcCheckboxRadioSwitch>
					<NcSelect
						v-if="kind === 'photos-existing'"
						v-model="selectedAlbum"
						:options="albumOptions"
						:inputLabel="t('tripbook', 'Album')"
						:placeholder="albums.length === 0 ? t('tripbook', 'You have no albums in Photos') : t('tripbook', 'Choose an album')"
						:clearable="false" />
				</template>

				<NcCheckboxRadioSwitch
					v-model="kind"
					type="radio"
					name="album-sync-kind"
					value="folder-existing">
					{{ t('tripbook', 'Link existing Nextcloud Files folder') }}
				</NcCheckboxRadioSwitch>
				<div v-if="kind === 'folder-existing'" class="album-sync__folder">
					<NcButton type="button" @click="chooseFolder">
						<template #icon>
							<FolderIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'Choose folder') }}
					</NcButton>
					<span v-if="folder" class="album-sync__folder-path">{{ folder.path }}</span>
				</div>

				<NcCheckboxRadioSwitch
					v-model="kind"
					type="radio"
					name="album-sync-kind"
					value="folder-create">
					{{ t('tripbook', 'Create new Nextcloud Files folder') }}
				</NcCheckboxRadioSwitch>
				<NcTextField
					v-if="kind === 'folder-create'"
					v-model="newFolderPath"
					:label="t('tripbook', 'Folder path')"
					labelOutside />

				<template v-if="immichConnected">
					<NcCheckboxRadioSwitch
						v-model="kind"
						type="radio"
						name="album-sync-kind"
						value="immich-create">
						{{ t('tripbook', 'Create new Immich album') }}
					</NcCheckboxRadioSwitch>
					<NcTextField
						v-if="kind === 'immich-create'"
						v-model="newImmichAlbumName"
						:label="t('tripbook', 'Immich album name')"
						labelOutside />

					<NcCheckboxRadioSwitch
						v-model="kind"
						type="radio"
						name="album-sync-kind"
						value="immich-existing">
						{{ t('tripbook', 'Link existing Immich album') }}
					</NcCheckboxRadioSwitch>
					<NcSelect
						v-if="kind === 'immich-existing'"
						v-model="selectedImmichAlbum"
						:options="immichAlbumOptions"
						:inputLabel="t('tripbook', 'Immich album')"
						:placeholder="immichAlbums.length === 0 ? t('tripbook', 'You have no albums in Immich') : t('tripbook', 'Choose an Immich album')"
						:clearable="false" />

					<NcNoteCard
						v-if="kind === 'immich-create' || kind === 'immich-existing'"
						type="info">
						{{ t('tripbook', 'To create albums or upload Tripbook photos to Immich, your Immich API key needs asset.upload, album.create and albumAsset.create permissions.') }}
					</NcNoteCard>
				</template>
			</fieldset>

			<div
				v-if="props.busy"
				class="album-sync__progress"
				role="status"
				aria-live="polite">
				<NcLoadingIcon :size="ICON_SIZE" />
				<span>{{ t('tripbook', 'Syncing…') }}</span>
			</div>
		</div>
	</NcDialog>
</template>

<style scoped lang="scss">
.album-sync {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding-bottom: calc(var(--default-grid-baseline) * 2);

	&__current {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 2);
		padding: calc(var(--default-grid-baseline) * 2.5);
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
		background: var(--color-background-hover);
	}

	&__current-label {
		margin: 0;
		overflow-wrap: anywhere;
	}

	&__current-actions {
		display: flex;
		flex-wrap: wrap;
		gap: calc(var(--default-grid-baseline) * 1.5);
	}

	&__hint {
		margin: 0;
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
	}

	&__options {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__folder {
		display: flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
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
