<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { GeocodeResult } from '../api/types.ts'
import type { LatLon } from '../utils/geo.ts'

import { computed, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import MapIcon from 'vue-material-design-icons/MapOutline.vue'
import CoordinatesField from './CoordinatesField.vue'
import MapCanvas from './MapCanvas.vue'
import { useGeocodeSearch } from '../composables/useGeocodeSearch.ts'
import { t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { useSettingsStore } from '../stores/settings.ts'

const props = defineProps<{
	latitude: number | null
	longitude: number | null
	error?: string
}>()

const emit = defineEmits<{
	/** A search result was chosen. */
	choose: [result: GeocodeResult]
	/** A point was picked on the map or typed in. */
	pick: [point: LatLon]
	clear: []
}>()

/** Close enough to recognize the surroundings of the pin. */
const PIN_VIEW_ZOOM = 12

const settings = useSettingsStore()
const search = useGeocodeSearch(settings.config.searchAsYouType)
const { results, searching, hasSearched } = search
const mapRequested = ref(false)

const pin = computed<LatLon | null>(() => props.latitude !== null && props.longitude !== null
	? { lat: props.latitude, lon: props.longitude }
	: null)
const searchPlaceholder = settings.config.searchAsYouType
	? t('tripbook', 'For example: Eiffel Tower, Paris')
	: t('tripbook', 'Type a place or an address and press Enter')
const showsMap = computed(() => mapRequested.value || pin.value !== null)
// The map reads it when it is created; later pins move the map themselves.
const startPosition = computed(() => pin.value === null ? null : { ...pin.value, zoom: PIN_VIEW_ZOOM })

function onChoose(result: GeocodeResult | null): void {
	if (result !== null) {
		emit('choose', result)
	}
}

function clear(): void {
	mapRequested.value = false
	emit('clear')
}
</script>

<template>
	<fieldset class="location-picker">
		<legend class="location-picker__legend">
			{{ t('tripbook', 'Location') }}
		</legend>
		<NcSelect
			:modelValue="null"
			:options="results"
			label="label"
			:filterable="false"
			:loading="searching"
			:inputLabel="t('tripbook', 'Search for a place or an address')"
			:placeholder="searchPlaceholder"
			@search="search.type"
			@keydown.enter="search.submit"
			@update:modelValue="onChoose">
			<template #no-options>
				<span v-if="!settings.config.searchAsYouType && !hasSearched">
					{{ t('tripbook', 'Press Enter to search') }}
				</span>
				<span v-else>
					{{ t('tripbook', 'No results') }}
				</span>
			</template>
		</NcSelect>
		<div class="location-picker__row">
			<CoordinatesField
				class="location-picker__coordinates"
				:pin="pin"
				@pick="emit('pick', $event)"
				@clear="clear" />
			<NcButton v-if="!showsMap" variant="secondary" @click="mapRequested = true">
				<template #icon>
					<MapIcon :size="ICON_SIZE" />
				</template>
				{{ t('tripbook', 'Pick on map') }}
			</NcButton>
			<NcButton v-if="showsMap" variant="tertiary" @click="clear">
				<template #icon>
					<CloseIcon :size="ICON_SIZE" />
				</template>
				{{ pin ? t('tripbook', 'Remove the location') : t('tripbook', 'Hide the map') }}
			</NcButton>
		</div>
		<MapCanvas
			v-if="showsMap"
			class="location-picker__map"
			role="region"
			:aria-label="t('tripbook', 'Map: click or drag the pin to set the location')"
			:places="[]"
			:styleUrl="settings.config.mapStyleUrl"
			:initialPosition="startPosition"
			:pin="pin"
			pickable
			@pick="emit('pick', $event)" />
		<p v-if="error" class="location-picker__error" role="alert">
			{{ error }}
		</p>
	</fieldset>
</template>

<style scoped lang="scss">
.location-picker {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);

	&__legend {
		font-weight: bold;
	}

	&__row {
		display: flex;
		flex-wrap: wrap;
		align-items: flex-end;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__coordinates {
		flex: 1 1 calc(var(--default-grid-baseline) * 60);
	}

	&__map {
		height: 240px;
		border-radius: var(--border-radius-large);
		overflow: hidden;
	}

	&__error {
		margin: 0;
		color: var(--color-error-text);
	}
}
</style>
