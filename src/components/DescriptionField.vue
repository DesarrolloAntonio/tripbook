<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcRichText from '@nextcloud/vue/components/NcRichText'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'

const description = defineModel<string>({ required: true })

defineProps<{
	error?: string
}>()

const previewing = ref(false)

const MIN_ROWS = 6
const MAX_ROWS = 16
/** Roughly the characters of a row in the form; only to guess how many rows wrapped lines take. */
const CHARACTERS_PER_ROW = 90

/** Tall enough for the text, within limits; the user can still drag it taller. */
const rows = computed(() => {
	const needed = description.value.split('\n').reduce((total, line) => total + Math.max(1, Math.ceil(line.length / CHARACTERS_PER_ROW)), 0)
	return Math.min(MAX_ROWS, Math.max(MIN_ROWS, needed + 1))
})
</script>

<template>
	<div class="description-field">
		<NcButton
			class="description-field__toggle"
			variant="tertiary"
			:pressed="previewing"
			@click="previewing = !previewing">
			{{ t('tripbook', 'Preview') }}
		</NcButton>
		<div v-if="previewing" class="description-field__preview" :aria-label="t('tripbook', 'Description preview')">
			<NcRichText v-if="description.trim()" :text="description" :useMarkdown="true" />
			<p v-else class="description-field__empty">
				{{ t('tripbook', 'Nothing to preview yet') }}
			</p>
		</div>
		<NcTextArea
			v-else
			v-model="description"
			:label="t('tripbook', 'Description (Markdown)')"
			:rows="rows"
			resize="vertical"
			:error="Boolean(error)"
			:helperText="error" />
	</div>
</template>

<style scoped lang="scss">
.description-field {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);

	&__toggle {
		align-self: flex-end;
	}

	&__preview {
		min-height: calc(var(--default-clickable-area) * 2);
		padding: calc(var(--default-grid-baseline) * 2);
		border: 2px solid var(--color-border-maxcontrast);
		border-radius: var(--border-radius-element);
	}

	&__empty {
		margin: 0;
		color: var(--color-text-maxcontrast);
	}
}
</style>
