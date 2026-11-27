<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Place, PlaceTravel } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcRichText from '@nextcloud/vue/components/NcRichText'
import OpenInNewIcon from 'vue-material-design-icons/OpenInNew.vue'
import CollectionChips from './CollectionChips.vue'
import MapCanvas from './MapCanvas.vue'
import { useSettingsStore } from '../stores/settings.ts'
import { travelText } from '../utils/formatTravel.ts'
import { hasCoordinates } from '../utils/placeGeoJson.ts'

const props = defineProps<{
	place: Place
	travel: PlaceTravel | null
}>()

/** Close enough to recognize the surroundings of a place. */
const STATIC_MAP_ZOOM = 12

const settings = useSettingsStore()

const drive = computed(() => props.place.latitude === null ? null : travelText(props.travel, settings.homeSet))
const externalLinks = computed(() => [
	{ label: t('tripbook', 'Website'), href: props.place.link },
	{ label: t('tripbook', 'Source'), href: props.place.sourceUrl },
].flatMap(({ label, href }) => href ? [{ label, href }] : []))
const mappedPlaces = computed(() => [props.place])
const mapPosition = computed(() => hasCoordinates(props.place)
	? { lat: props.place.latitude, lon: props.place.longitude, zoom: STATIC_MAP_ZOOM }
	: null)
</script>

<template>
	<div class="place-details">
		<p v-if="place.locationText" class="place-details__location">
			{{ place.locationText }}
		</p>
		<p v-if="drive" class="place-details__secondary">
			{{ drive }}
		</p>
		<!-- Keyed by position: the map only reads its position when it is created. A group, not an image: the map's attribution links are focusable. -->
		<MapCanvas
			v-if="mapPosition"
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
		<div class="place-details__links">
			<NcButton
				v-for="link in externalLinks"
				:key="link.href"
				:href="link.href"
				target="_blank"
				rel="noopener noreferrer">
				<template #icon>
					<OpenInNewIcon :size="20" />
				</template>
				{{ link.label }}
			</NcButton>
		</div>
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

	&__location {
		margin: 0;
		font-weight: bold;
	}

	&__secondary {
		margin: 0;
		color: var(--color-text-maxcontrast);
	}

	&__map {
		height: 180px;
		border-radius: var(--border-radius-large);
		overflow: hidden;
	}

	&__links {
		display: flex;
		flex-wrap: wrap;
		gap: var(--default-grid-baseline);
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
