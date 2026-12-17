<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripsMapEntry, TripsStats } from '../api/types.ts'
import type { TripFilter } from '../models/tripsFilter.ts'

import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import TripIcon from 'vue-material-design-icons/BagSuitcaseOutline.vue'
import StatsIcon from 'vue-material-design-icons/ChartBar.vue'
import MapIcon from 'vue-material-design-icons/MapOutline.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import GridIcon from 'vue-material-design-icons/ViewGridOutline.vue'
import NewTripDialog from '../components/NewTripDialog.vue'
import TripCard from '../components/TripCard.vue'
import TripsOverviewMap from '../components/TripsOverviewMap.vue'
import TripsStatsPanel from '../components/TripsStatsPanel.vue'
import { getTripRoute, getTripsMap, getTripsStats } from '../api/trips.ts'
import { n, t } from '../l10n.ts'
import { countByTripFilter, filterTrips, sortTripsForDisplay } from '../models/tripsFilter.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { reportError } from '../reportError.ts'
import { RouteName } from '../routeNames.ts'
import { useSettingsStore } from '../stores/settings.ts'
import { useTripsStore } from '../stores/trips.ts'

const route = useRoute()
const router = useRouter()
const trips = useTripsStore()
const { mapStyleUrl } = useSettingsStore().config

type TripsViewMode = 'grid' | 'map' | 'stats'

function initialViewMode(queryView: unknown): TripsViewMode {
	if (queryView === 'map' || queryView === 'stats') {
		return queryView
	}
	return 'grid'
}

const activeFilter = ref<TripFilter>('all')
const search = ref('')
const creating = ref(false)
const viewMode = ref<TripsViewMode>(initialViewMode(route.query.view))
const mapEntries = ref<TripsMapEntry[]>([])
const mapLoaded = ref(false)
const loadingMap = ref(false)
const tripStats = ref<TripsStats | null>(null)
const statsLoaded = ref(false)
const loadingStats = ref(false)
let completingDistances = false
let unmounted = false

const orderedTrips = computed(() => sortTripsForDisplay(trips.items))
const counts = computed(() => countByTripFilter(orderedTrips.value))
const visibleTrips = computed(() => filterTrips(orderedTrips.value, activeFilter.value, search.value))
const isFiltered = computed(() => activeFilter.value !== 'all' || search.value.trim() !== '')
const showSearch = computed(() => trips.items.length > 3 || search.value !== '')
const subtitle = computed(() => {
	if (!isFiltered.value) {
		return n('tripbook', '%n trip', '%n trips', trips.items.length)
	}
	return t('tripbook', '{shown} of {total} trips', { shown: visibleTrips.value.length, total: trips.items.length })
})

const filterPills = computed<Array<{ id: TripFilter, label: string, count: number }>>(() => [
	{ id: 'all', label: t('tripbook', 'All'), count: counts.value.all },
	{ id: 'planned', label: t('tripbook', 'Planned'), count: counts.value.planned },
	{ id: 'photos', label: t('tripbook', 'With photos'), count: counts.value.photos },
	{ id: 'shared', label: t('tripbook', 'Shared'), count: counts.value.shared },
])

onMounted(async () => {
	try {
		await trips.load()
		if (viewMode.value === 'map') {
			await loadOverviewMap()
		} else if (viewMode.value === 'stats') {
			await Promise.all([loadStats(), loadOverviewMap()])
		}
	} catch (error) {
		reportError(t('tripbook', 'Could not load the trips'), error)
	}
})

onBeforeUnmount(() => {
	unmounted = true
})

async function completeMissingDistances(): Promise<void> {
	if (completingDistances || unmounted || viewMode.value !== 'stats' || tripStats.value === null) {
		return
	}
	const pendingIds = tripStats.value.trips
		.filter((trip) => trip.distanceEstimated && trip.distanceM !== null && trip.distanceM > 0)
		.map((trip) => trip.id)
	if (pendingIds.length === 0) {
		return
	}

	completingDistances = true
	let requested = false
	try {
		for (const tripId of pendingIds) {
			if (unmounted || viewMode.value !== 'stats') {
				return
			}
			requested = true
			await getTripRoute(tripId).catch(() => null)
		}
		if (requested && !unmounted && viewMode.value === 'stats') {
			const refreshed = await getTripsStats().catch(() => null)
			if (refreshed !== null && !unmounted && viewMode.value === 'stats') {
				tripStats.value = refreshed
			}
		}
	} finally {
		completingDistances = false
	}
}

function resetFilters(): void {
	activeFilter.value = 'all'
	search.value = ''
}

async function loadOverviewMap(): Promise<void> {
	if (mapLoaded.value || loadingMap.value) {
		return
	}
	loadingMap.value = true
	try {
		mapEntries.value = await getTripsMap()
		mapLoaded.value = true
	} catch (error) {
		reportError(t('tripbook', 'Could not load the map'), error)
	} finally {
		loadingMap.value = false
	}
}

async function loadStats(): Promise<void> {
	if (loadingStats.value) {
		return
	}
	if (!statsLoaded.value) {
		loadingStats.value = true
		try {
			tripStats.value = await getTripsStats()
			statsLoaded.value = true
		} catch (error) {
			reportError(t('tripbook', 'Could not load travel statistics'), error)
		} finally {
			loadingStats.value = false
		}
	}
	if (!unmounted && viewMode.value === 'stats') {
		void completeMissingDistances()
	}
}

async function setViewMode(mode: TripsViewMode): Promise<void> {
	viewMode.value = mode
	const nextQuery = { ...route.query }
	if (mode === 'grid') {
		delete nextQuery.view
	} else {
		nextQuery.view = mode
	}
	void router.replace({ query: nextQuery })
	if (mode === 'map') {
		await loadOverviewMap()
	} else if (mode === 'stats') {
		await Promise.all([loadStats(), loadOverviewMap()])
	}
}

function openTrip(tripId: string): void {
	void router.push({ name: RouteName.Trip, params: { tripId } })
}
</script>

<template>
	<NcAppContent :pageHeading="t('tripbook', 'Trips')">
		<div class="trips-view" :class="{ 'trips-view--sticky-header': viewMode !== 'map' }">
			<header class="trips-view__header">
				<div class="trips-view__title">
					<h2>{{ t('tripbook', 'Trips') }}</h2>
					<p v-if="trips.items.length > 0" class="trips-view__subtitle">
						{{ subtitle }}
					</p>
				</div>
				<div class="trips-view__header-actions">
					<div
						v-if="trips.items.length > 0"
						class="trips-view__mode"
						role="group"
						:aria-label="t('tripbook', 'View mode')">
						<button
							type="button"
							class="trips-view__mode-btn"
							:class="{ 'trips-view__mode-btn--active': viewMode === 'grid' }"
							:aria-pressed="viewMode === 'grid'"
							@click="setViewMode('grid')">
							<GridIcon :size="ICON_SIZE" />
							<span>{{ t('tripbook', 'Grid') }}</span>
						</button>
						<button
							type="button"
							class="trips-view__mode-btn"
							:class="{ 'trips-view__mode-btn--active': viewMode === 'map' }"
							:aria-pressed="viewMode === 'map'"
							@click="setViewMode('map')">
							<MapIcon :size="ICON_SIZE" />
							<span>{{ t('tripbook', 'Map') }}</span>
						</button>
						<button
							type="button"
							class="trips-view__mode-btn"
							:class="{ 'trips-view__mode-btn--active': viewMode === 'stats' }"
							:aria-pressed="viewMode === 'stats'"
							@click="setViewMode('stats')">
							<StatsIcon :size="ICON_SIZE" />
							<span>{{ t('tripbook', 'Summary') }}</span>
						</button>
					</div>
					<NcButton variant="primary" @click="creating = true">
						<template #icon>
							<PlusIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'New trip') }}
					</NcButton>
				</div>
			</header>

			<div v-if="trips.items.length > 0 && viewMode !== 'stats'" class="trips-view__controls">
				<div class="trips-view__filters" role="group" :aria-label="t('tripbook', 'Filter trips')">
					<button
						v-for="pill in filterPills"
						:key="pill.id"
						type="button"
						class="trips-view__pill"
						:class="{ 'trips-view__pill--active': activeFilter === pill.id }"
						:aria-pressed="activeFilter === pill.id"
						@click="activeFilter = pill.id">
						<span>{{ pill.label }}</span>
						<span class="trips-view__pill-count">{{ pill.count }}</span>
					</button>
				</div>

				<NcTextField
					v-if="showSearch"
					class="trips-view__search"
					:modelValue="search"
					:label="t('tripbook', 'Search trips')"
					trailingButtonIcon="close"
					:showTrailingButton="search !== ''"
					:trailingButtonLabel="t('tripbook', 'Clear search')"
					@update:modelValue="search = String($event)"
					@trailingButtonClick="search = ''" />
			</div>

			<NcEmptyContent
				v-if="trips.loaded && trips.items.length === 0"
				:name="t('tripbook', 'No trips yet')"
				:description="t('tripbook', 'Plan an upcoming trip or create one from an album or a folder of photos')">
				<template #icon>
					<TripIcon :size="48" />
				</template>
				<template #action>
					<NcButton variant="primary" @click="creating = true">
						<template #icon>
							<PlusIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'New trip') }}
					</NcButton>
				</template>
			</NcEmptyContent>

			<NcEmptyContent
				v-else-if="trips.loaded && visibleTrips.length === 0 && isFiltered"
				:name="t('tripbook', 'No matching trips')"
				:description="showSearch ? t('tripbook', 'Try another filter or clear your search') : t('tripbook', 'Try another filter')">
				<template #icon>
					<TripIcon :size="48" />
				</template>
				<template #action>
					<NcButton @click="resetFilters">
						{{ t('tripbook', 'Reset filters') }}
					</NcButton>
				</template>
			</NcEmptyContent>

			<TripsStatsPanel
				v-else-if="viewMode === 'stats' && trips.items.length > 0"
				:stats="tripStats"
				:trips="orderedTrips"
				:mapEntries="mapEntries"
				:loading="loadingStats"
				:loadingMap="loadingMap"
				:styleUrl="mapStyleUrl" />

			<TripsOverviewMap
				v-else-if="viewMode === 'map' && visibleTrips.length > 0"
				:trips="visibleTrips"
				:entries="mapEntries"
				:loading="loadingMap"
				:styleUrl="mapStyleUrl"
				@openTrip="openTrip" />

			<ul v-else-if="visibleTrips.length > 0" class="trips-view__grid" :aria-label="t('tripbook', 'Trips')">
				<li v-for="trip in visibleTrips" :key="trip.id">
					<TripCard :trip="trip" />
				</li>
			</ul>
		</div>

		<NewTripDialog v-if="creating" v-model:open="creating" />
	</NcAppContent>
</template>

<style scoped lang="scss">
.trips-view {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 4);
	padding: calc(var(--default-grid-baseline) * 4);

	&__header {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: calc(var(--default-grid-baseline) * 3);
		// Leaves room for the toggle of the navigation, which floats over the start of the content.
		padding-inline-start: calc(var(--default-clickable-area) + var(--default-grid-baseline) * 2);
	}

	// Grid and Summary views share the same sticky header behavior (Map stays untouched):
	// Desktop (> 768 px): sticky single-row header keeps Nextcloud's floating navigation toggle in its left gutter.
	// Mobile/tablet (<= 768 px): pin only a slim ~52 px title bar for the toggle while the mode switcher and
	// "New trip" button scroll naturally with the page, keeping a single scroll container (.app-content).
	&--sticky-header {
		padding-top: 0;
	}

	@media (min-width: 769px) {
		&--sticky-header &__header {
			position: sticky;
			top: 0;
			z-index: 3;
			margin: 0 calc(var(--default-grid-baseline) * -4);
			padding: calc(var(--default-grid-baseline) * 3) calc(var(--default-grid-baseline) * 4);
			padding-inline-start: calc(var(--default-clickable-area) + var(--default-grid-baseline) * 6);
			background-color: var(--color-main-background);
			border-bottom: 1px solid var(--color-border);
		}
	}

	@media (max-width: 768px) {
		&--sticky-header &__header {
			display: contents;
		}

		&--sticky-header &__title {
			position: sticky;
			top: 0;
			z-index: 3;
			align-items: center;
			min-height: calc(var(--default-clickable-area) + var(--default-grid-baseline) * 2);
			margin: 0 calc(var(--default-grid-baseline) * -4);
			padding: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 4);
			padding-inline-start: calc(var(--default-clickable-area) + var(--default-grid-baseline) * 6);
			background-color: var(--color-main-background);
			border-bottom: 1px solid var(--color-border);
		}
	}

	&__title {
		display: flex;
		flex-wrap: wrap;
		align-items: baseline;
		gap: calc(var(--default-grid-baseline) * 2);

		h2 {
			margin: 0;
		}
	}

	&__subtitle {
		margin: 0;
		color: var(--color-text-maxcontrast);
	}

	&__header-actions {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 3);
	}

	&__mode {
		display: inline-flex;
		padding: 2px;
		border: 1px solid var(--color-border-dark);
		border-radius: var(--border-radius-pill);
		background-color: var(--color-background-dark);
	}

	&__mode-btn {
		display: inline-flex;
		align-items: center;
		gap: var(--default-grid-baseline);
		min-height: 32px;
		padding: 0 calc(var(--default-grid-baseline) * 3);
		border: 0;
		border-radius: var(--border-radius-pill);
		background-color: transparent;
		color: var(--color-main-text);
		font: inherit;
		font-size: var(--font-size-small);
		cursor: pointer;

		&--active {
			background-color: var(--color-main-background);
			font-weight: 600;
			box-shadow: 0 1px 3px var(--color-box-shadow);
		}
	}

	&__controls {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: calc(var(--default-grid-baseline) * 3);
	}

	&__filters {
		display: flex;
		flex-wrap: wrap;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__pill {
		display: inline-flex;
		align-items: center;
		gap: var(--default-grid-baseline);
		min-height: 36px;
		padding: 0 calc(var(--default-grid-baseline) * 3);
		border: 1px solid var(--color-border-dark);
		border-radius: var(--border-radius-pill);
		background-color: var(--color-main-background);
		color: var(--color-main-text);
		font: inherit;
		font-size: var(--font-size-small);
		cursor: pointer;

		&:hover {
			background-color: var(--color-background-hover);
		}

		&--active {
			border-color: var(--color-primary-element);
			background-color: var(--color-primary-element);
			color: var(--color-primary-element-text);
			font-weight: 600;

			&:hover {
				background-color: var(--color-primary-element-hover);
			}
		}
	}

	&__pill-count {
		opacity: 0.8;
	}

	&__search {
		width: min(280px, 100%);
	}

	&__grid {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(min(280px, 100%), 1fr));
		gap: calc(var(--default-grid-baseline) * 4);
		margin: 0;
		padding: 0;
		list-style: none;
	}
}
</style>
