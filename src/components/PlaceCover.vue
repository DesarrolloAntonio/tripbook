<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PlaceSummary } from '../api/types.ts'
import type { PreviewSize } from '../utils/coverPreview.ts'

import { t } from '@nextcloud/l10n'
import ImageOffIcon from 'vue-material-design-icons/ImageOffOutline.vue'
import { photoPreviewUrl } from '../api/photos.ts'
import { CARD_PREVIEW_WIDTH, coverPreviewSize } from '../utils/coverPreview.ts'

withDefaults(defineProps<{
	place: Pick<PlaceSummary, 'coverPhotoId'>
	/** The size to ask the server for; larger covers (the sidebar) need a larger picture. */
	previewSize?: PreviewSize
}>(), { previewSize: () => coverPreviewSize(CARD_PREVIEW_WIDTH) })
</script>

<template>
	<img
		v-if="place.coverPhotoId !== null"
		class="place-cover"
		:src="photoPreviewUrl(place.coverPhotoId, previewSize.width, previewSize.height)"
		alt=""
		loading="lazy">
	<div
		v-else
		class="place-cover place-cover--empty"
		role="img"
		:aria-label="t('tripbook', 'No photo')">
		<ImageOffIcon :size="48" />
	</div>
</template>

<style scoped lang="scss">
@use '../styles/cover.scss';

.place-cover {
	width: 100%;
	aspect-ratio: cover.$cover-aspect;
	object-fit: cover;
	background-color: var(--color-background-dark);

	&--empty {
		display: flex;
		align-items: center;
		justify-content: center;
		color: var(--color-text-maxcontrast);
	}
}
</style>
