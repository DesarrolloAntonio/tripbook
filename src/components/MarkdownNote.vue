<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcRichText from '@nextcloud/vue/components/NcRichText'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import EditIcon from 'vue-material-design-icons/PencilOutline.vue'
import { t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'

const props = defineProps<{
	/** Stored Markdown note; null when empty. */
	value: string | null
	/** Accessible label of the textarea and edit button. */
	label: string
	/** Quiet button shown when there is no note yet; omitted to keep empty slots invisible. */
	addLabel?: string
}>()

const emit = defineEmits<{
	/** Null clears the note. */
	save: [value: string | null]
}>()

const editing = ref(false)
const draft = ref('')
const form = ref<HTMLFormElement | null>(null)

const hasText = computed(() => props.value !== null && props.value.trim() !== '')

async function edit(): Promise<void> {
	draft.value = props.value ?? ''
	editing.value = true
	await nextTick()
	const textarea = form.value?.querySelector<HTMLTextAreaElement>('textarea')
	textarea?.scrollIntoView?.({ block: 'nearest' })
	textarea?.focus()
}

function cancel(): void {
	editing.value = false
}

function submit(): void {
	const next = draft.value.trim() === '' ? null : draft.value
	editing.value = false
	if (next !== props.value) {
		emit('save', next)
	}
}

defineExpose({ edit })
</script>

<template>
	<form
		v-if="editing"
		ref="form"
		class="markdown-note__form"
		@submit.prevent="submit"
		@keydown.esc="cancel">
		<NcTextArea
			v-model="draft"
			:label="props.label"
			:rows="3"
			resize="vertical" />
		<div class="markdown-note__actions">
			<NcButton size="small" variant="tertiary" @click="cancel">
				{{ t('tripbook', 'Cancel') }}
			</NcButton>
			<NcButton size="small" type="submit" variant="primary">
				{{ t('tripbook', 'Save') }}
			</NcButton>
		</div>
	</form>
	<div v-else-if="hasText" class="markdown-note">
		<div class="markdown-note__body">
			<NcRichText :text="props.value!" :useMarkdown="true" />
		</div>
		<NcButton
			class="markdown-note__edit"
			variant="tertiary"
			:aria-label="t('tripbook', 'Edit {field}', { field: props.label })"
			@click="edit">
			<template #icon>
				<EditIcon :size="ICON_SIZE" />
			</template>
		</NcButton>
	</div>
	<NcButton
		v-else-if="props.addLabel"
		class="markdown-note__add"
		size="small"
		variant="tertiary"
		@click="edit">
		<template #icon>
			<EditIcon :size="ICON_SIZE" />
		</template>
		{{ props.addLabel }}
	</NcButton>
</template>

<style scoped lang="scss">
.markdown-note {
	display: flex;
	align-items: flex-start;
	gap: var(--default-grid-baseline);

	&__body {
		flex: 1;
		min-width: 0;
	}

	&__edit {
		flex-shrink: 0;
	}

	&__add {
		align-self: flex-start;
	}

	&__form {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__actions {
		display: flex;
		justify-content: flex-end;
		gap: calc(var(--default-grid-baseline) * 2);
	}
}
</style>
