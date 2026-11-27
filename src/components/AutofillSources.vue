<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { AutofillSource } from '../api/types.ts'
import type { FilledField } from '../models/autofillDraft.ts'

import { t } from '@nextcloud/l10n'
import { sourceName } from '../models/autofillDraft.ts'

defineProps<{
	filled: FilledField[]
	sources: AutofillSource[]
	aiAvailable: boolean
}>()
</script>

<template>
	<div class="autofill-sources">
		<ul v-if="filled.length > 0" class="autofill-sources__filled" :aria-label="t('tripbook', 'Filled in from the web')">
			<li v-for="field in filled" :key="field.field">
				{{ field.label }}
				<span class="autofill-sources__badge">{{ sourceName(field.source, aiAvailable) ?? t('tripbook', 'Suggested') }}</span>
			</li>
		</ul>
		<ul class="autofill-sources__links" :aria-label="t('tripbook', 'Sources')">
			<template v-for="source in sources" :key="source.kind">
				<li v-if="sourceName(source.kind, aiAvailable) !== undefined">
					<a
						v-if="source.url !== null"
						:href="source.url"
						target="_blank"
						rel="noopener noreferrer">{{ sourceName(source.kind, aiAvailable) }}</a>
					<template v-else>
						{{ sourceName(source.kind, aiAvailable) }}
					</template>
				</li>
			</template>
		</ul>
	</div>
</template>

<style scoped lang="scss">
.autofill-sources {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);

	ul {
		display: flex;
		flex-wrap: wrap;
		gap: calc(var(--default-grid-baseline) * 2);
		margin: 0;
		padding: 0;
		list-style: none;
	}

	&__badge {
		padding: 0 calc(var(--default-grid-baseline) * 2);
		border-radius: var(--border-radius-pill);
		background-color: var(--color-background-dark);
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small, 0.85em);
	}
}
</style>
