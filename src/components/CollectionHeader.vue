<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Collection } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import InlineEditableText from './InlineEditableText.vue'
import { useCollectionEditing } from '../composables/useCollectionEditing.ts'

const props = defineProps<{
	collection: Collection
}>()

const { change } = useCollectionEditing()

function rename(text: string): void {
	const name = text.trim()
	if (name !== '' && name !== props.collection.name) {
		void change(props.collection, { name })
	}
}

function describe(text: string): void {
	const trimmed = text.trim()
	const description = trimmed === '' ? null : trimmed
	if (description !== props.collection.description) {
		void change(props.collection, { description })
	}
}
</script>

<template>
	<header class="collection-header">
		<InlineEditableText :value="collection.name" :label="t('tripbook', 'Collection name')" @save="rename">
			<h2 class="collection-header__name">
				{{ collection.name }}
			</h2>
		</InlineEditableText>
		<InlineEditableText
			:value="collection.description ?? ''"
			:label="t('tripbook', 'Collection description')"
			multiline
			@save="describe">
			<p v-if="collection.description" class="collection-header__description">
				{{ collection.description }}
			</p>
			<p v-else class="collection-header__description collection-header__description--empty">
				{{ t('tripbook', 'No description yet') }}
			</p>
		</InlineEditableText>
	</header>
</template>

<style scoped lang="scss">
.collection-header {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);
	padding: calc(var(--default-grid-baseline) * 4) calc(var(--default-grid-baseline) * 4) 0;

	&__name {
		margin: 0;
	}

	&__description {
		margin: 0;
		white-space: pre-line;

		&--empty {
			color: var(--color-text-maxcontrast);
		}
	}
}
</style>
