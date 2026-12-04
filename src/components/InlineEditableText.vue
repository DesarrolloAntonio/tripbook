<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import PencilIcon from 'vue-material-design-icons/PencilOutline.vue'
import { ICON_SIZE } from '../models/ui.ts'

const props = defineProps<{
	/** The text to edit. */
	value: string
	/** Names the field and the button that starts editing it. */
	label: string
	multiline?: boolean
}>()

const emit = defineEmits<{
	/** The edit was confirmed with the text as typed. */
	save: [text: string]
}>()

const editing = ref(false)
const draft = ref('')

function start(): void {
	draft.value = props.value
	editing.value = true
}

function save(): void {
	editing.value = false
	emit('save', draft.value)
}
</script>

<template>
	<form
		v-if="editing"
		class="inline-editable-text"
		@submit.prevent="save"
		@keydown.esc="editing = false">
		<NcTextArea v-if="multiline" v-model="draft" :label="label" />
		<NcTextField v-else v-model="draft" :label="label" />
		<NcButton type="submit" variant="primary">
			{{ t('tripbook', 'Save') }}
		</NcButton>
		<NcButton variant="tertiary" @click="editing = false">
			{{ t('tripbook', 'Cancel') }}
		</NcButton>
	</form>
	<div v-else class="inline-editable-text">
		<slot />
		<NcButton variant="tertiary" :aria-label="t('tripbook', 'Edit {field}', { field: label })" @click="start">
			<template #icon>
				<PencilIcon :size="ICON_SIZE" />
			</template>
		</NcButton>
	</div>
</template>

<style scoped lang="scss">
.inline-editable-text {
	display: flex;
	align-items: flex-end;
	gap: calc(var(--default-grid-baseline) * 2);

	// The field gives way, not the buttons: a squeezed button cuts its label.
	:deep(.button-vue) {
		flex-shrink: 0;
	}
}
</style>
