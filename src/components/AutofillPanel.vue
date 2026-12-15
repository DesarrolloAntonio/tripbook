<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { AutofillSource, PhotoSuggestion } from '../api/types.ts'
import type { AutofillStatus } from '../composables/useAutofill.ts'
import type { FilledField } from '../models/autofillDraft.ts'

import { computed, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import AutofillSources from './AutofillSources.vue'
import PhotoSuggestions from './PhotoSuggestions.vue'
import { t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'

const props = defineProps<{
	status: AutofillStatus
	filled: FilledField[]
	sources: AutofillSource[]
	aiAvailable: boolean
	suggestions: PhotoSuggestion[]
	/** The full URLs of the chosen suggestions. */
	selected: string[]
}>()

const emit = defineEmits<{
	start: [query: string]
	keepWaiting: []
	select: [fullUrl: string, chosen: boolean]
}>()

const query = ref('')
const running = computed(() => props.status === 'running')
const canStart = computed(() => query.value.trim() !== '' && !running.value)

const problem = computed(() => {
	const problems: Partial<Record<AutofillStatus, string>> = {
		failed: t('tripbook', 'Nothing found for this search. Try another name.'),
		timedOut: t('tripbook', 'This is taking longer than usual.'),
		disabled: t('tripbook', 'Filling in from the web is turned off on this server.'),
	}
	return problems[props.status]
})

function start(): void {
	if (canStart.value) {
		emit('start', query.value)
	}
}
</script>

<template>
	<section class="autofill-panel" :aria-label="t('tripbook', 'Fill in from the web')">
		<div class="autofill-panel__search">
			<NcTextField
				v-model="query"
				:label="t('tripbook', 'Fill in from the web')"
				:helperText="t('tripbook', 'Type the name of a place; blank fields are filled in.')"
				@keydown.enter.prevent="start" />
			<NcButton class="autofill-panel__submit" :disabled="!canStart" @click="start">
				{{ t('tripbook', 'Fill in') }}
			</NcButton>
		</div>
		<div role="status">
			<NcLoadingIcon v-if="running" :size="ICON_SIZE" :name="t('tripbook', 'Looking it up…')" />
			<p v-else-if="problem !== undefined" class="autofill-panel__problem">
				{{ problem }}
			</p>
		</div>
		<!-- Searching again would reuse the same running draft on the server: only waiting helps. -->
		<NcButton v-if="status === 'timedOut'" class="autofill-panel__keep-waiting" @click="emit('keepWaiting')">
			{{ t('tripbook', 'Keep waiting') }}
		</NcButton>
		<template v-if="status === 'done'">
			<AutofillSources :filled="filled" :sources="sources" :aiAvailable="aiAvailable" />
			<PhotoSuggestions :suggestions="suggestions" :selected="selected" @select="(url, chosen) => emit('select', url, chosen)" />
		</template>
	</section>
</template>

<style scoped lang="scss">
.autofill-panel {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	padding: calc(var(--default-grid-baseline) * 3);
	border-radius: var(--border-radius-large);
	background-color: var(--color-background-hover);

	&__search {
		display: flex;
		align-items: flex-start;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__submit {
		flex-shrink: 0;
	}

	&__keep-waiting {
		align-self: flex-start;
	}

	&__problem {
		margin: 0;
		color: var(--color-text-maxcontrast);
	}
}
</style>
