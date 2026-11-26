<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { n, t } from '@nextcloud/l10n'
import { computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import ActiveFilterChips from '../components/ActiveFilterChips.vue'
import FiltersBar from '../components/FiltersBar.vue'
import MapCanvas from '../components/MapCanvas.vue'
import { MAX_MAP_PLACES, useMapPlaces } from '../composables/useMapPlaces.ts'
import { useMapPosition } from '../composables/useMapPosition.ts'
import { usePlaceFilterEditing } from '../composables/usePlaceFilterEditing.ts'
import { toRouteQuery, withoutFilter } from '../models/placeQuery.ts'
import { reportError } from '../reportError.ts'
import { RouteName } from '../routeNames.ts'
import { useSettingsStore } from '../stores/settings.ts'
import { placesBounds } from '../utils/placeGeoJson.ts'

const router = useRouter()
const settings = useSettingsStore()
const { filter, collectionFixed, apply } = usePlaceFilterEditing()
const { places, truncated, hiddenNoTravel, loaded } = useMapPlaces(filter)
const { initial, remember } = useMapPosition()

const home = computed(() => settings.settings?.home ?? undefined)
const nothingToShow = computed(() => loaded.value && placesBounds(places.value) === null)

onMounted(async () => {
	try {
		await settings.load()
	} catch (error) {
		reportError(t('tripbook', 'Could not load the settings'), error)
	}
})

function openPlace(id: string): Promise<unknown> {
	return router.push({ name: RouteName.Place, params: { id }, query: toRouteQuery(filter.value) })
}
</script>

<template>
	<NcAppContent :pageHeading="t('tripbook', 'Map')">
		<div class="map-view">
			<FiltersBar
				:filter="filter"
				:homeSet="settings.homeSet"
				:hiddenNoTravel="hiddenNoTravel"
				:collectionFixed="collectionFixed"
				@update:filter="apply" />
			<ActiveFilterChips :filter="filter" @remove="apply(withoutFilter(filter, $event))" />
			<NcNoteCard v-if="truncated" type="info">
				{{ n('tripbook', 'Showing the first %n place; narrow the filters to see the rest.', 'Showing the first %n places; narrow the filters to see the rest.', MAX_MAP_PLACES) }}
			</NcNoteCard>
			<NcNoteCard v-if="nothingToShow" type="info">
				{{ t('tripbook', 'No place with coordinates matches your filters.') }}
			</NcNoteCard>
			<MapCanvas
				class="map-view__map"
				role="region"
				:aria-label="t('tripbook', 'Map of places')"
				:places="places"
				:home="home"
				:styleUrl="settings.config.mapStyleUrl"
				:initialPosition="initial"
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
