<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Photo } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { ref, watch } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ArrowLeftIcon from 'vue-material-design-icons/ArrowLeft.vue'
import ArrowRightIcon from 'vue-material-design-icons/ArrowRight.vue'
import DeleteIcon from 'vue-material-design-icons/DeleteOutline.vue'
import ImageIcon from 'vue-material-design-icons/ImageOutline.vue'
import { photoPreviewUrl } from '../api/photos.ts'
import { ICON_SIZE } from '../models/ui.ts'

const props = defineProps<{
	photo: Photo
	isCover: boolean
	isFirst: boolean
	isLast: boolean
}>()

const emit = defineEmits<{
	setCover: []
	move: [offset: number]
	remove: []
	'update:caption': [caption: string]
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
function commitCaption(): void {
	if (caption.value !== committed.value) {
		committed.value = caption.value
		emit('update:caption', caption.value)
	}
}
</script>

<template>
	<figure class="photo-tile">
		<img
			class="photo-tile__image"
			:src="photoPreviewUrl(photo.id, THUMBNAIL_SIZE, THUMBNAIL_SIZE)"
			:alt="photo.caption ?? ''"
			loading="lazy"
			draggable="true">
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

	&__image {
		display: block;
		width: 100%;
		aspect-ratio: 1;
		object-fit: cover;
		border-radius: var(--border-radius-large);
		background-color: var(--color-background-dark);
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
