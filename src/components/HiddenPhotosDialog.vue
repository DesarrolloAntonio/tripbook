<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripPhoto } from '../api/types.ts'

import { watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import ShowIcon from 'vue-material-design-icons/EyeOutline.vue'
import { tripPhotoPreviewUrl } from '../api/trips.ts'
import { useEscapeToClose } from '../composables/useEscapeToClose.ts'
import { t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'

const open = defineModel<boolean>('open', { required: true })

const props = defineProps<{
	photos: TripPhoto[]
}>()

const emit = defineEmits<{
	restore: [photoId: string]
}>()

useEscapeToClose(open)

const PREVIEW_SIZE = 256

watch(() => props.photos.length, (count) => {
	if (count === 0) {
		open.value = false
	}
})
</script>

<template>
	<NcDialog
		v-model:open="open"
		:name="t('tripbook', 'Hidden photos')"
		size="normal">
		<ul class="hidden-photos">
			<li v-for="photo in props.photos" :key="photo.id" class="hidden-photos__item">
				<img
					class="hidden-photos__thumb"
					:src="tripPhotoPreviewUrl(photo.id, PREVIEW_SIZE, PREVIEW_SIZE)"
					alt=""
					loading="lazy">
				<NcButton size="small" variant="secondary" @click="emit('restore', photo.id)">
					<template #icon>
						<ShowIcon :size="ICON_SIZE" />
					</template>
					{{ t('tripbook', 'Show again') }}
				</NcButton>
			</li>
		</ul>
	</NcDialog>
</template>

<style scoped lang="scss">
.hidden-photos {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
	gap: calc(var(--default-grid-baseline) * 3);
	padding: 0;
	margin: 0;
	list-style: none;

	&__item {
		display: flex;
		flex-direction: column;
		gap: var(--default-grid-baseline);
	}

	&__thumb {
		width: 100%;
		aspect-ratio: 1;
		border-radius: var(--border-radius-element);
		background: var(--color-background-dark);
		object-fit: cover;
	}
}
</style>
