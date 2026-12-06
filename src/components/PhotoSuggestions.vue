<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PhotoSuggestion } from '../api/types.ts'

import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import { t } from '../l10n.ts'

defineProps<{
	suggestions: PhotoSuggestion[]
	/** The full URLs of the chosen suggestions. */
	selected: string[]
}>()

const emit = defineEmits<{
	select: [fullUrl: string, chosen: boolean]
}>()
</script>

<template>
	<section v-if="suggestions.length > 0" class="photo-suggestions">
		<h3 class="photo-suggestions__title">
			{{ t('tripbook', 'Photos from Wikimedia Commons') }}
		</h3>
		<p class="photo-suggestions__hint">
			{{ t('tripbook', 'The ones you choose are added when the place is saved.') }}
		</p>
		<ul class="photo-suggestions__grid">
			<li v-for="(suggestion, index) in suggestions" :key="suggestion.fullUrl" class="photo-suggestions__item">
				<img
					class="photo-suggestions__thumb"
					:src="suggestion.thumbUrl"
					alt=""
					loading="lazy">
				<NcCheckboxRadioSwitch
					:modelValue="selected.includes(suggestion.fullUrl)"
					@update:modelValue="emit('select', suggestion.fullUrl, $event)">
					{{ t('tripbook', 'Add photo {position}', { position: index + 1 }) }}
				</NcCheckboxRadioSwitch>
				<small class="photo-suggestions__credit">
					{{ suggestion.author }}
					·
					<a :href="suggestion.pageUrl" target="_blank" rel="noopener noreferrer">{{ t('tripbook', 'Source') }}</a>
					·
					<a
						v-if="suggestion.licenseUrl"
						:href="suggestion.licenseUrl"
						target="_blank"
						rel="noopener noreferrer">{{ suggestion.license }}</a>
					<template v-else>
						{{ suggestion.license }}
					</template>
				</small>
			</li>
		</ul>
	</section>
</template>

<style scoped lang="scss">
@use '../styles/cover.scss';

.photo-suggestions {
	&__title,
	&__hint {
		margin: 0;
	}

	&__hint {
		color: var(--color-text-maxcontrast);
	}

	&__grid {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(calc(var(--default-grid-baseline) * 36), 1fr));
		gap: calc(var(--default-grid-baseline) * 3);
		margin: calc(var(--default-grid-baseline) * 2) 0 0;
		padding: 0;
		list-style: none;
	}

	&__thumb {
		width: 100%;
		aspect-ratio: cover.$cover-aspect;
		object-fit: cover;
		border-radius: var(--border-radius-element);
	}

	&__credit {
		color: var(--color-text-maxcontrast);
	}
}
</style>
