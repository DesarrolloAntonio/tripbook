<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Photo } from '../api/types.ts'

import { ref, toRef } from 'vue'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import ImageMultipleIcon from 'vue-material-design-icons/ImageMultipleOutline.vue'
import PhotoPicker from './PhotoPicker.vue'
import PhotoTile from './PhotoTile.vue'
import { usePhotoReorder } from '../composables/usePhotoReorder.ts'
import { usePhotoUpload } from '../composables/usePhotoUpload.ts'
import { usePlacePhotos } from '../composables/usePlacePhotos.ts'
import { t } from '../l10n.ts'

const props = defineProps<{
	placeId: string
	coverPhotoId: string | null
}>()

const emit = defineEmits<{
	setCover: [photoId: string]
}>()

const { photos, refresh, write, changeCaption, remove } = usePlacePhotos(toRef(props, 'placeId'))
const { uploads, enqueue } = usePhotoUpload(toRef(props, 'placeId'), refresh)
const { moveBy, startDrag, endDrag, dropOn } = usePhotoReorder(photos, write)

const photoToDelete = ref<Photo>()

const deleteButtons = [
	{ label: t('tripbook', 'Cancel'), variant: 'tertiary' as const },
	{ label: t('tripbook', 'Delete'), variant: 'error' as const, callback: () => photoToDelete.value && remove(photoToDelete.value) },
]

function dropFiles(event: DragEvent): void {
	// A dragged photo carries no files.
	void enqueue(event.dataTransfer?.files ?? [])
}
</script>

<template>
	<div
		class="photos-tab"
		@dragover.prevent
		@drop.prevent="dropFiles">
		<PhotoPicker :uploads="uploads" @pick="enqueue" />
		<ul v-if="photos.length > 0" class="photos-tab__grid">
			<li
				v-for="(photo, index) in photos"
				:key="photo.id"
				@dragstart="startDrag($event, photo)"
				@dragend="endDrag"
				@dragover.prevent
				@drop.prevent="dropOn(photo)">
				<PhotoTile
					:photo="photo"
					:isCover="photo.id === coverPhotoId"
					:isFirst="index === 0"
					:isLast="index === photos.length - 1"
					:saveCaption="(caption) => changeCaption(photo, caption)"
					@setCover="emit('setCover', photo.id)"
					@move="moveBy(photo, $event)"
					@remove="photoToDelete = photo" />
			</li>
		</ul>
		<NcEmptyContent v-else :name="t('tripbook', 'No photos yet')" :description="t('tripbook', 'Drop images here or add them with the button')">
			<template #icon>
				<ImageMultipleIcon />
			</template>
		</NcEmptyContent>
		<NcDialog
			:open="photoToDelete !== undefined"
			:name="t('tripbook', 'Delete photo')"
			:message="t('tripbook', 'Delete this photo? This cannot be undone.')"
			:buttons="deleteButtons"
			@update:open="photoToDelete = undefined" />
	</div>
</template>

<style scoped lang="scss">
.photos-tab {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding: calc(var(--default-grid-baseline) * 3);

	&__grid {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
		gap: calc(var(--default-grid-baseline) * 2);
		margin: 0;
		padding: 0;
		list-style: none;
	}
}
</style>
