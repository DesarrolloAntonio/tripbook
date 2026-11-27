<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Upload } from '../composables/usePhotoUpload.ts'

import { t } from '@nextcloud/l10n'
import { ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcProgressBar from '@nextcloud/vue/components/NcProgressBar'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import { PHOTO_ACCEPT } from '../models/photoFile.ts'
import { ICON_SIZE } from '../models/ui.ts'

defineProps<{
	uploads: Upload[]
}>()

const emit = defineEmits<{
	pick: [files: File[]]
}>()

const PERCENT = 100

const fileInput = ref<HTMLInputElement | null>(null)

function pickFiles(): void {
	const input = fileInput.value
	if (input?.files) {
		emit('pick', [...input.files])
		// Lets the same file be picked again.
		input.value = ''
	}
}
</script>

<template>
	<div class="photo-picker">
		<NcButton @click="fileInput?.click()">
			<template #icon>
				<PlusIcon :size="ICON_SIZE" />
			</template>
			{{ t('tripbook', 'Add photos') }}
		</NcButton>
		<input
			ref="fileInput"
			class="photo-picker__file-input"
			type="file"
			multiple
			:accept="PHOTO_ACCEPT"
			:aria-label="t('tripbook', 'Choose photos to upload')"
			@change="pickFiles">
		<NcProgressBar
			v-for="(upload, index) in uploads"
			:key="index"
			:value="upload.progress * PERCENT"
			:aria-label="t('tripbook', 'Uploading {name}', { name: upload.name })" />
	</div>
</template>

<style scoped lang="scss">
.photo-picker {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);

	&__file-input {
		display: none;
	}
}
</style>
