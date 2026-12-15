<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Collection } from '../api/types.ts'

import InlineEditableText from './InlineEditableText.vue'
import { useCollectionEditing } from '../composables/useCollectionEditing.ts'
import { t } from '../l10n.ts'

defineProps<{
	collection: Collection
}>()

const { rename, describe } = useCollectionEditing()
</script>

<template>
	<!-- Keyed: an edit begun on one collection is not carried over to the next one shown. -->
	<header :key="collection.id" class="collection-header">
		<InlineEditableText :value="collection.name" :label="t('tripbook', 'Collection name')" @save="rename(collection, $event)">
			<h2 class="collection-header__name">
				{{ collection.name }}
			</h2>
		</InlineEditableText>
		<InlineEditableText
			:value="collection.description ?? ''"
			:label="t('tripbook', 'Collection description')"
			multiline
			@save="describe(collection, $event)">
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
	// Leaves room for the toggle of the navigation, which floats over the start of the content.
	padding-inline-start: calc(var(--default-clickable-area) + var(--default-grid-baseline) * 2);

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
