<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripPhoto } from '../api/types.ts'

import { generateUrl } from '@nextcloud/router'
import { computed, onBeforeUnmount, onMounted } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcModal from '@nextcloud/vue/components/NcModal'
import PreviousIcon from 'vue-material-design-icons/ChevronLeft.vue'
import NextIcon from 'vue-material-design-icons/ChevronRight.vue'
import { tripPhotoPreviewUrl } from '../api/trips.ts'
import { t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'

/** The photo shown; null closes the lightbox. */
const index = defineModel<number | null>('index', { required: true })

const props = defineProps<{
	/** The photos in the order they are browsed. */
	photos: TripPhoto[]
	previewUrl?: (id: string, width: number, height: number) => string
	hideFileLink?: boolean
}>()

/** Large enough for a full screen, small enough to load quickly. */
const PREVIEW_SIZE = 2048

const photo = computed(() => index.value === null ? undefined : props.photos[index.value])
const hasPrevious = computed(() => index.value !== null && index.value > 0)
const hasNext = computed(() => index.value !== null && index.value < props.photos.length - 1)

function previous(): void {
	if (hasPrevious.value) {
		index.value = index.value! - 1
	}
}

function next(): void {
	if (hasNext.value) {
		index.value = index.value! + 1
	}
}

function close(): void {
	index.value = null
}

function onKey(event: KeyboardEvent): void {
	const actions: Record<string, () => void> = { ArrowLeft: previous, ArrowRight: next, Escape: close }
	actions[event.key]?.()
}

onMounted(() => document.addEventListener('keydown', onKey))
onBeforeUnmount(() => document.removeEventListener('keydown', onKey))
</script>

<template>
	<NcModal
		v-if="photo"
		size="full"
		dark
		:name="t('tripbook', 'Photo')"
		:closeOnClickOutside="false"
		@close="close">
		<div class="photo-lightbox">
			<img :src="(props.previewUrl ?? tripPhotoPreviewUrl)(photo.id, PREVIEW_SIZE, PREVIEW_SIZE)" alt="">
			<NcButton
				class="photo-lightbox__previous"
				variant="tertiary"
				:disabled="!hasPrevious"
				:aria-label="t('tripbook', 'Previous photo')"
				@click="previous">
				<template #icon>
					<PreviousIcon :size="ICON_SIZE * 2" />
				</template>
			</NcButton>
			<NcButton
				class="photo-lightbox__next"
				variant="tertiary"
				:disabled="!hasNext"
				:aria-label="t('tripbook', 'Next photo')"
				@click="next">
				<template #icon>
					<NextIcon :size="ICON_SIZE * 2" />
				</template>
			</NcButton>
			<div class="photo-lightbox__actions">
				<!-- What the page offers to do with the photo on screen. -->
				<slot name="actions" :photo="photo" />
			</div>
			<a
				v-if="!props.hideFileLink"
				class="photo-lightbox__file"
				:href="generateUrl(`/f/${photo.fileId}`)"
				target="_blank"
				rel="noopener">
				{{ t('tripbook', 'Open in Files') }}
			</a>
		</div>
	</NcModal>
</template>

<style scoped lang="scss">
.photo-lightbox {
	position: relative;
	display: flex;
	align-items: center;
	justify-content: center;
	width: 100%;
	height: 100%;

	img {
		max-width: 100%;
		max-height: 100%;
		object-fit: contain;
	}

	&__previous,
	&__next {
		position: absolute;
		top: 50%;
		transform: translateY(-50%);
	}

	&__previous {
		inset-inline-start: calc(var(--default-grid-baseline) * 2);
	}

	&__next {
		inset-inline-end: calc(var(--default-grid-baseline) * 2);
	}

	&__actions {
		position: absolute;
		bottom: calc(var(--default-grid-baseline) * 3);
		inset-inline-start: calc(var(--default-grid-baseline) * 3);
	}

	&__file {
		position: absolute;
		bottom: calc(var(--default-grid-baseline) * 3);
		inset-inline-end: calc(var(--default-grid-baseline) * 3);
		color: #fff;
		text-decoration: underline;
	}
}
</style>
