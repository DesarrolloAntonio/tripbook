<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PlaceFilter } from '../api/places.ts'

import { computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import ActiveFilterChips from '../components/ActiveFilterChips.vue'
import FiltersBar from '../components/FiltersBar.vue'
import MapCanvas from '../components/MapCanvas.vue'
import { useMapPosition } from '../composables/useMapPosition.ts'
import { usePlaceFilterEditing } from '../composables/usePlaceFilterEditing.ts'
import { useRoutePlaceQuery } from '../composables/useRoutePlaceQuery.ts'
import { t } from '../l10n.ts'
import { toRouteQuery, withoutFilter } from '../models/placeQuery.ts'
import { reportError } from '../reportError.ts'
import { RouteName } from '../routeNames.ts'
import { MAX_MAP_PLACES, usePlacesStore } from '../stores/places.ts'
import { useSettingsStore } from '../stores/settings.ts'
import { hasCoordinates } from '../utils/placeGeoJson.ts'

const route = useRoute()
const router = useRouter()
const places = usePlacesStore()
const settings = useSettingsStore()
const { filter, collectionFixed } = usePlaceFilterEditing()
const { initial, requested, remember, withPosition } = useMapPosition()
useRoutePlaceQuery('map')

const home = computed(() => settings.settings?.home ?? undefined)
const selectedPlaceId = computed(() => typeof route.params.id === 'string' ? route.params.id : null)
const nothingToShow = computed(() => places.isMapLoadedFor(filter.value) && !places.mapItems.some(hasCoordinates))

onMounted(async () => {
	try {
		await settings.load()
	} catch (error) {
		reportError(t('tripbook', 'Could not load the settings'), error)
	}
})

/** Filtering must not move the map: the position stays in the URL. */
function applyFilter(changed: PlaceFilter): Promise<unknown> {
	return router.push({ query: withPosition(toRouteQuery(changed)) })
}

function openPlace(id: string): Promise<unknown> {
	return router.push({ name: RouteName.MapPlace, params: { id }, query: withPosition(toRouteQuery(filter.value)) })
}
</script>

<template>
	<NcAppContent :pageHeading="t('tripbook', 'Map')">
		<div class="map-view">
			<FiltersBar
				:filter="filter"
				:homeSet="settings.homeSet"
				:hiddenNoTravel="places.mapHiddenNoTravel"
				:collectionFixed="collectionFixed"
				@update:filter="applyFilter" />
			<ActiveFilterChips :filter="filter" @remove="(key, value) => applyFilter(withoutFilter(filter, key, value))" />
			<NcNoteCard v-if="places.mapTruncated" type="info">
				{{ t('tripbook', 'Showing the first {count} places; narrow the filters to see the rest.', { count: MAX_MAP_PLACES }) }}
			</NcNoteCard>
			<NcNoteCard v-if="nothingToShow" type="info">
				{{ t('tripbook', 'No place with coordinates matches your filters.') }}
			</NcNoteCard>
			<MapCanvas
				class="map-view__map"
				role="region"
				:aria-label="t('tripbook', 'Map of places')"
				:places="places.mapItems"
				:home="home"
				:styleUrl="settings.config.mapStyleUrl"
				:initialPosition="initial"
				:lookAt="requested"
				:selectedId="selectedPlaceId"
				@select="openPlace"
				@move="remember" />
		</div>
	</NcAppContent>
</template>

<style scoped lang="scss">
.map-view {
	display: flex;
	flex-direction: column;
	height: 100%;
}

.map-view__map {
	flex: 1 1 0;
	min-height: 0;
}
</style>
