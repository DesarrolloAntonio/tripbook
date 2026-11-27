<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Upload } from '../composables/usePhotoUpload.ts'

import { t } from '@nextcloud/l10n'
import PhotoPicker from './PhotoPicker.vue'

defineProps<{
	pending: File[]
	uploads: Upload[]
}>()

const emit = defineEmits<{
	add: [files: File[]]
}>()
</script>

<template>
	<div class="pending-photos">
		<PhotoPicker :uploads="uploads" @pick="emit('add', $event)" />
		<template v-if="pending.length > 0">
			<p class="pending-photos__hint">
				{{ t('tripbook', 'Uploaded when the place is saved:') }}
			</p>
			<ul class="pending-photos__list">
				<li v-for="(file, index) in pending" :key="index">
					{{ file.name }}
				</li>
			</ul>
		</template>
	</div>
</template>

<style scoped lang="scss">
.pending-photos {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);

	&__hint {
		margin: 0;
		color: var(--color-text-maxcontrast);
	}

	&__list {
		margin: 0;
		padding-inline-start: calc(var(--default-grid-baseline) * 4);
	}
}
</style>
