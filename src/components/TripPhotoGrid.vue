<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripPhoto } from '../api/types.ts'

import { computed, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import TripPhotoTile from './TripPhotoTile.vue'
import { n, t } from '../l10n.ts'

const props = defineProps<{
	photos: TripPhoto[]
	previewUrl?: (id: string, width: number, height: number) => string
}>()

const emit = defineEmits<{
	open: [photoId: string]
	/** A photo has no preview. */
	missing: []
}>()

/** Grids longer than this start folded to one row (seven photos plus the "+N" tile). */
const MAX_COLLAPSED = 8

const expanded = ref(false)
const foldable = computed(() => props.photos.length > MAX_COLLAPSED)
const visible = computed(() => foldable.value && !expanded.value ? props.photos.slice(0, MAX_COLLAPSED - 1) : props.photos)
const remaining = computed(() => props.photos.length - visible.value.length)
</script>

<template>
	<div class="trip-photo-grid-wrap">
		<ul class="trip-photo-grid">
			<li v-for="photo in visible" :key="photo.id">
				<TripPhotoTile
					:photo="photo"
					:previewUrl="props.previewUrl"
					@open="emit('open', $event)"
					@missing="emit('missing')" />
			</li>
			<li v-if="remaining > 0">
				<button
					type="button"
					class="trip-photo-grid__more"
					:aria-label="n('tripbook', 'Show %n more photo', 'Show %n more photos', remaining)"
					@click="expanded = true">
					<span class="trip-photo-grid__more-count">+{{ remaining }}</span>
					<span class="trip-photo-grid__more-label">{{ t('tripbook', 'Show all') }}</span>
				</button>
			</li>
		</ul>
		<NcButton
			v-if="foldable && expanded"
			class="trip-photo-grid__fewer"
			size="small"
			variant="tertiary"
			@click="expanded = false">
			{{ t('tripbook', 'Show fewer') }}
		</NcButton>
	</div>
</template>

<style scoped lang="scss">
.trip-photo-grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
	gap: calc(var(--default-grid-baseline) * 2);

	&__more {
		display: flex;
		flex-direction: column;
		align-items: center;
		justify-content: center;
		gap: var(--default-grid-baseline);
		width: 100%;
		aspect-ratio: 1;
		padding: calc(var(--default-grid-baseline) * 2);
		margin: 0;
		border: 1px dashed var(--color-border-dark);
		border-radius: var(--border-radius-element);
		background: var(--color-background-hover);
		color: var(--color-main-text);
		cursor: pointer;

		&:hover {
			background: var(--color-background-dark);
		}

		&:focus-visible {
			outline: 2px solid var(--color-main-text);
			outline-offset: 2px;
		}
	}

	&__more-count {
		font-size: 1.4em;
		font-weight: bold;
	}

	&__more-label {
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small, 0.85em);
	}

	&__fewer {
		margin-top: calc(var(--default-grid-baseline) * 2);
	}
}
</style>
