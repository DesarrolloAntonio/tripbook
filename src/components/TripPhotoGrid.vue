<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripPhoto } from '../api/types.ts'

import TripPhotoTile from './TripPhotoTile.vue'

defineProps<{
	photos: TripPhoto[]
}>()

const emit = defineEmits<{
	open: [photoId: string]
	/** A photo has no preview. */
	missing: []
}>()
</script>

<template>
	<ul class="trip-photo-grid">
		<li v-for="photo in photos" :key="photo.id">
			<TripPhotoTile :photo="photo" @open="emit('open', $event)" @missing="emit('missing')" />
		</li>
	</ul>
</template>

<style scoped lang="scss">
.trip-photo-grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
	gap: calc(var(--default-grid-baseline) * 2);
}
</style>
