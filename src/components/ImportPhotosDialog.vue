<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Album } from '../api/albums.ts'
import type { TripPhotoSource } from '../api/types.ts'
import type { PickedFolder } from '../utils/pickFolder.ts'

import { computed, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import FolderIcon from 'vue-material-design-icons/FolderOutline.vue'
import { albumFileIds, listAlbums } from '../api/albums.ts'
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
}>()

const emit = defineEmits<{
	import: [source: TripPhotoSource]
}>()

useEscapeToClose(open)

const { photosEnabled } = useSettingsStore().config

const kind = ref<'album' | 'folder'>(photosEnabled ? 'album' : 'folder')
const albums = ref<Album[]>([])
const album = ref<Album | null>(null)
const folder = ref<PickedFolder | null>(null)
const preparing = ref(false)

const albumOptions = computed(() => albums.value.map((option) => ({
	...option,
	label: n('tripbook', '{name} ({count} photo)', '{name} ({count} photos)', option.count, { name: option.name, count: option.count }),
})))

const albumTooLarge = computed(() => kind.value === 'album' && (album.value?.count ?? 0) > MAX_IMPORT_FILES)
const valid = computed(() => kind.value === 'album' ? album.value !== null && !albumTooLarge.value : folder.value !== null)

const buttons = computed(() => [
	{ label: t('tripbook', 'Cancel') },
	{
		label: t('tripbook', 'Add photos'),
		type: 'submit' as const,
		variant: 'primary' as const,
		disabled: !valid.value || props.importing || preparing.value,
	},
])

watch(open, async (isOpen) => {
	if (!isOpen) {
		return
	}
	album.value = null
	folder.value = null
	if (photosEnabled && albums.value.length === 0) {
		try {
			albums.value = await listAlbums()
		} catch (error) {
			reportError(t('tripbook', 'Could not load your albums'), error)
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
		const source: TripPhotoSource = kind.value === 'folder'
			? { folderId: folder.value!.id }
			: { fileIds: await albumFileIds(album.value!.name), album: album.value!.name }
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
		</div>
	</NcDialog>
</template>

<style scoped lang="scss">
.import-photos {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	padding-bottom: calc(var(--default-grid-baseline) * 2);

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
}
</style>
