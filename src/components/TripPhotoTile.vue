<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripPhoto } from '../api/types.ts'

import { ref } from 'vue'
import ImageOffIcon from 'vue-material-design-icons/ImageOffOutline.vue'
import { tripPhotoPreviewUrl } from '../api/trips.ts'
import { t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'

const props = defineProps<{
	photo: TripPhoto
	previewUrl?: (id: string, width: number, height: number) => string
}>()

const emit = defineEmits<{
	open: [photoId: string]
	/** The photo has no preview. */
	missing: []
}>()

/** Square previews, sharp on a high-density screen at the tile's size. */
const PREVIEW_SIZE = 256

/** The file is gone or has no preview. */
const missing = ref(false)

function reportMissing(): void {
	missing.value = true
	emit('missing')
}
</script>

<template>
	<button
		type="button"
		class="trip-photo-tile"
		:aria-label="t('tripbook', 'Open photo')"
		@click="emit('open', props.photo.id)">
		<img
			v-if="!missing"
			:src="(props.previewUrl ?? tripPhotoPreviewUrl)(props.photo.id, PREVIEW_SIZE, PREVIEW_SIZE)"
			alt=""
			loading="lazy"
			@error="reportMissing">
		<span v-else class="trip-photo-tile__missing">
			<ImageOffIcon :size="ICON_SIZE" />
		</span>
	</button>
</template>

<style scoped lang="scss">
.trip-photo-tile {
	display: block;
	width: 100%;
	aspect-ratio: 1;
	padding: 0;
	margin: 0;
	overflow: hidden;
	border: none;
	border-radius: var(--border-radius-element);
	background: var(--color-background-dark);
	cursor: pointer;

	img {
		width: 100%;
		height: 100%;
		object-fit: cover;
	}

	&:focus-visible {
		outline: 2px solid var(--color-main-text);
		outline-offset: 2px;
	}

	&__missing {
		display: flex;
		align-items: center;
		justify-content: center;
		height: 100%;
		color: var(--color-text-maxcontrast);
	}
}
</style>
