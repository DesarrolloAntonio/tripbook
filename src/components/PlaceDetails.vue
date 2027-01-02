<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Place } from '../api/types.ts'

import { computed, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcRichText from '@nextcloud/vue/components/NcRichText'
import OpenInNewIcon from 'vue-material-design-icons/OpenInNew.vue'
import CollectionChips from './CollectionChips.vue'
import MapCanvas from './MapCanvas.vue'
import { t } from '../l10n.ts'
import { PLACE_ZOOM } from '../models/mapPosition.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { useSettingsStore } from '../stores/settings.ts'
import { hasCoordinates } from '../utils/placeGeoJson.ts'

const props = defineProps<{
	place: Place
}>()

const settings = useSettingsStore()
const mapCanvas = ref<InstanceType<typeof MapCanvas> | null>(null)

function captureMapImage(): Promise<string | null> {
	return mapCanvas.value?.captureImage?.() ?? Promise.resolve(null)
}

defineExpose({ captureMapImage })

const mappedPlaces = computed(() => [props.place])
const mapPosition = computed(() => hasCoordinates(props.place)
	? { lat: props.place.latitude, lon: props.place.longitude, zoom: PLACE_ZOOM }
	: null)
</script>

<template>
	<div class="place-details">
		<!-- Keyed by position: the map only reads its position when it is created. A group, not an image: the map's attribution links are focusable. -->
		<MapCanvas
			v-if="mapPosition"
			ref="mapCanvas"
			:key="`${mapPosition.lat},${mapPosition.lon}`"
			class="place-details__map"
			role="group"
			:aria-label="t('tripbook', 'Map showing {name}', { name: place.name })"
			:places="mappedPlaces"
			:styleUrl="settings.config.mapStyleUrl"
			:initialPosition="mapPosition"
			staticView />
		<NcRichText
			v-if="place.description"
			:text="place.description"
			:useMarkdown="true" />
		<NcButton
			v-if="place.sourceUrl"
			class="place-details__source"
			:href="place.sourceUrl"
			target="_blank"
			rel="noopener noreferrer">
			<template #icon>
				<OpenInNewIcon :size="ICON_SIZE" />
			</template>
			{{ t('tripbook', 'Source') }}
		</NcButton>
		<ul v-if="place.tags.length > 0" class="place-details__tags" :aria-label="t('tripbook', 'Tags')">
			<li v-for="tag in place.tags" :key="tag">
				{{ tag }}
			</li>
		</ul>
		<CollectionChips :placeId="place.id" />
	</div>
</template>

<style scoped lang="scss">
.place-details {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding: calc(var(--default-grid-baseline) * 3);

	&__map {
		height: 180px;
		border-radius: var(--border-radius-large);
		overflow: hidden;
	}

	&__source {
		align-self: flex-start;
	}

	&__tags {
		display: flex;
		flex-wrap: wrap;
		gap: var(--default-grid-baseline);
		margin: 0;
		padding: 0;
		list-style: none;
		color: var(--color-text-maxcontrast);
	}
}
</style>
