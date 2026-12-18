<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Photo } from '../api/types.ts'

import { ref, watch } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ArrowLeftIcon from 'vue-material-design-icons/ArrowLeft.vue'
import ArrowRightIcon from 'vue-material-design-icons/ArrowRight.vue'
import DeleteIcon from 'vue-material-design-icons/DeleteOutline.vue'
import ImageIcon from 'vue-material-design-icons/ImageOutline.vue'
import { photoPreviewUrl } from '../api/photos.ts'
import { t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'

const props = defineProps<{
	photo: Photo
	isCover: boolean
	isFirst: boolean
	isLast: boolean
	/** Saves the caption and tells whether it was saved. */
	saveCaption: (caption: string) => Promise<boolean>
}>()

const emit = defineEmits<{
	open: []
	setCover: []
	move: [offset: number]
	remove: []
}>()

const THUMBNAIL_SIZE = 256

const caption = ref(props.photo.caption ?? '')
// The caption last sent: the photo only shows it after the save and reload, and Enter is followed by a blur.
const committed = ref(caption.value)
watch(() => props.photo.caption, (saved) => {
	caption.value = saved ?? ''
	committed.value = caption.value
})

/** Saves the caption when it was edited (on leaving the field or Enter). */
async function commitCaption(): Promise<void> {
	const sent = caption.value
	if (sent === committed.value) {
		return
	}
	committed.value = sent
	const saved = await props.saveCaption(sent)
	if (!saved && committed.value === sent) {
		// It stays as typed and is not committed: leaving the field or Enter sends it again.
		committed.value = props.photo.caption ?? ''
	}
}
</script>

<template>
	<figure class="photo-tile">
		<button
			type="button"
			class="photo-tile__trigger"
			:aria-label="t('tripbook', 'Open photo')"
			draggable="true"
			@click="emit('open')">
			<img
				class="photo-tile__image"
				:src="photoPreviewUrl(photo.id, THUMBNAIL_SIZE, THUMBNAIL_SIZE)"
				:alt="photo.caption ?? ''"
				loading="lazy"
				draggable="false">
		</button>
		<span v-if="isCover" class="photo-tile__cover-badge">{{ t('tripbook', 'Cover') }}</span>
		<NcActions class="photo-tile__actions" :aria-label="t('tripbook', 'Photo actions')">
			<NcActionButton v-if="!isCover" @click="emit('setCover')">
				<template #icon>
					<ImageIcon :size="ICON_SIZE" />
				</template>
				{{ t('tripbook', 'Set as cover') }}
			</NcActionButton>
			<NcActionButton v-if="!isFirst" @click="emit('move', -1)">
				<template #icon>
					<ArrowLeftIcon :size="ICON_SIZE" />
				</template>
				{{ t('tripbook', 'Move earlier') }}
			</NcActionButton>
			<NcActionButton v-if="!isLast" @click="emit('move', 1)">
				<template #icon>
					<ArrowRightIcon :size="ICON_SIZE" />
				</template>
				{{ t('tripbook', 'Move later') }}
			</NcActionButton>
			<NcActionButton @click="emit('remove')">
				<template #icon>
					<DeleteIcon :size="ICON_SIZE" />
				</template>
				{{ t('tripbook', 'Delete') }}
			</NcActionButton>
		</NcActions>
		<NcTextField
			v-model="caption"
			class="photo-tile__caption"
			:label="t('tripbook', 'Caption')"
			labelOutside
			@blur="commitCaption"
			@keydown.enter="commitCaption" />
		<figcaption v-if="photo.attribution" class="photo-tile__attribution">
			<a
				v-if="photo.sourceUrl"
				:href="photo.sourceUrl"
				target="_blank"
				rel="noopener noreferrer">{{ photo.attribution }}</a>
			<template v-else>
				{{ photo.attribution }}
			</template>
		</figcaption>
	</figure>
</template>

<style scoped lang="scss">
.photo-tile {
	position: relative;
	margin: 0;

	&__trigger {
		display: block;
		width: 100%;
		padding: 0;
		margin: 0;
		border: none;
		border-radius: var(--border-radius-large);
		background: none;
		overflow: hidden;
		cursor: pointer;

		&:focus-visible {
			outline: 2px solid var(--color-main-text);
			outline-offset: 2px;
		}
	}

	&__image {
		display: block;
		width: 100%;
		aspect-ratio: 1;
		object-fit: cover;
		border-radius: var(--border-radius-large);
		background-color: var(--color-background-dark);
		transition: transform 0.15s ease;
	}

	&__trigger:hover &__image {
		transform: scale(1.03);
	}

	&__cover-badge {
		position: absolute;
		top: var(--default-grid-baseline);
		inset-inline-start: var(--default-grid-baseline);
		padding: 0 var(--default-grid-baseline);
		border-radius: var(--border-radius-pill);
		background-color: var(--color-primary-element);
		color: var(--color-primary-element-text);
		font-size: var(--font-size-small);
		pointer-events: none;
	}

	&__actions {
		position: absolute;
		top: 0;
		inset-inline-end: 0;
	}

	&__attribution {
		font-size: var(--font-size-small);
		color: var(--color-text-maxcontrast);
		overflow-wrap: anywhere;
	}
}
</style>
