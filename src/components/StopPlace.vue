<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { StopPlaceLink } from '../models/stopPlaces.ts'

import NcButton from '@nextcloud/vue/components/NcButton'
import PlaceIcon from 'vue-material-design-icons/MapMarkerCheckOutline.vue'
import { usePlaceNavigation } from '../composables/usePlaceNavigation.ts'
import { t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'

const props = defineProps<{
	link: StopPlaceLink
}>()

const emit = defineEmits<{
	/** The stop was at the suggested place. */
	confirm: []
	/** It was not. */
	reject: []
}>()

const { placeLocation } = usePlaceNavigation()
</script>

<template>
	<RouterLink v-if="props.link.kind === 'confirmed'" class="stop-place stop-place--confirmed" :to="placeLocation(props.link.place.id)">
		<PlaceIcon :size="ICON_SIZE" />
		{{ props.link.place.name }}
	</RouterLink>
	<div v-else class="stop-place stop-place--suggested">
		<span>{{ t('tripbook', 'Is this {place}?', { place: props.link.place.name }) }}</span>
		<NcButton size="small" variant="secondary" @click="emit('confirm')">
			{{ t('tripbook', 'Yes, I was here') }}
		</NcButton>
		<NcButton size="small" variant="tertiary" @click="emit('reject')">
			{{ t('tripbook', 'No') }}
		</NcButton>
	</div>
</template>

<style scoped lang="scss">
.stop-place {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: calc(var(--default-grid-baseline) * 2);
	margin-top: var(--default-grid-baseline);

	&--confirmed {
		gap: var(--default-grid-baseline);
		width: fit-content;
		color: var(--color-primary-element);

		&:hover,
		&:focus-visible {
			text-decoration: underline;
		}
	}
}
</style>
