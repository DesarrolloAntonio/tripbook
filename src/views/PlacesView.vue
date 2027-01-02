<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { computed, ref, watchEffect } from 'vue'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcButton from '@nextcloud/vue/components/NcButton'
import DownloadIcon from 'vue-material-design-icons/DownloadOutline.vue'
import UploadIcon from 'vue-material-design-icons/UploadOutline.vue'
import ActiveFilterChips from '../components/ActiveFilterChips.vue'
import CardSizeMenu from '../components/CardSizeMenu.vue'
import CollectionHeader from '../components/CollectionHeader.vue'
import EmptyState from '../components/EmptyState.vue'
import FiltersBar from '../components/FiltersBar.vue'
import ImportPlacesDialog from '../components/ImportPlacesDialog.vue'
import PlaceExportDialog from '../components/PlaceExportDialog.vue'
import PlacesBanner from '../components/PlacesBanner.vue'
import PlacesGrid from '../components/PlacesGrid.vue'
import { usePlaceFilterEditing } from '../composables/usePlaceFilterEditing.ts'
import { useRoutePlaceQuery } from '../composables/useRoutePlaceQuery.ts'
import { t } from '../l10n.ts'
import { activeFilterKeys, withoutFilter } from '../models/placeQuery.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { reportError } from '../reportError.ts'
import { useCollectionsStore } from '../stores/collections.ts'
import { usePlacesStore } from '../stores/places.ts'
import { useSettingsStore } from '../stores/settings.ts'
import { useStatsStore } from '../stores/stats.ts'
import { pickBannerPlaces } from '../utils/bannerPlace.ts'

const places = usePlacesStore()
const stats = useStatsStore()
const collections = useCollectionsStore()
const settings = useSettingsStore()
const { filter, collectionId, collectionFixed, apply, clear } = usePlaceFilterEditing()
useRoutePlaceQuery()

const importOpen = ref(false)
const exportOpen = ref(false)
const collection = computed(() => collectionId.value === undefined ? undefined : collections.find(collectionId.value))
const isEmpty = computed(() => places.loaded && places.items.length === 0)
const isFiltered = computed(() => activeFilterKeys(filter.value).length > 0)
const exportTitle = computed(() => collection.value?.name ?? t('tripbook', 'Places'))
const exportFilterSummary = computed(() => isFiltered.value ? t('tripbook', 'Filtered selection') : null)

const bannerPlaceIds = ref<string[]>([])
const bannerPlaces = computed(() => {
	const planned = places.items.filter((place) => place.status === 'planned')
	const preferred = pickBannerPlaces(planned, bannerPlaceIds.value)
	return preferred.length > 0 ? preferred : pickBannerPlaces(places.items, bannerPlaceIds.value)
})
watchEffect(() => {
	const ids = bannerPlaces.value.map((place) => place.id)
	// Only a real change: a new but equal array would pick again, endlessly.
	if (ids.join() !== bannerPlaceIds.value.join()) {
		bannerPlaceIds.value = ids
	}
})
const showBanner = computed(() => collection.value === undefined && !isFiltered.value && !isEmpty.value && stats.stats !== null)

async function loadMore(): Promise<void> {
	try {
		await places.loadPage(false)
	} catch (error) {
		reportError(t('tripbook', 'Could not load more places'), error)
	}
}

async function onPlacesImported(): Promise<void> {
	try {
		await Promise.all([places.loadPage(true), stats.load(), collections.load()])
	} catch (error) {
		reportError(t('tripbook', 'Could not reload places'), error)
	}
}
</script>

<template>
	<NcAppContent :pageHeading="t('tripbook', 'Places')">
		<CollectionHeader v-if="collection" :collection="collection" />
		<FiltersBar
			:filter="filter"
			:homeSet="settings.homeSet"
			:hiddenNoTravel="places.hiddenNoTravel"
			:collectionFixed="collectionFixed"
			@update:filter="apply">
			<template #view>
				<NcButton
					variant="secondary"
					:title="t('tripbook', 'Import places')"
					@click="importOpen = true">
					<template #icon>
						<UploadIcon :size="ICON_SIZE" />
					</template>
					{{ t('tripbook', 'Import') }}
				</NcButton>
				<NcButton
					variant="tertiary"
					:disabled="places.items.length === 0"
					:title="t('tripbook', 'Export places')"
					@click="exportOpen = true">
					<template #icon>
						<DownloadIcon :size="ICON_SIZE" />
					</template>
					{{ t('tripbook', 'Export') }}
				</NcButton>
				<CardSizeMenu />
			</template>
		</FiltersBar>
		<!-- Under the search bar: the start of the content's first row belongs to the navigation toggle. -->
		<PlacesBanner
			v-if="showBanner && bannerPlaces.length > 0"
			:places="bannerPlaces"
			:placeCount="stats.stats?.all ?? 0"
			:plannedCount="stats.stats?.planned"
			:collectionCount="collections.items.length" />
		<ActiveFilterChips :filter="filter" @remove="(key, value) => apply(withoutFilter(filter, key, value))" />
		<EmptyState
			v-if="isEmpty"
			:filtered="isFiltered"
			@clearFilters="clear"
			@import="importOpen = true" />
		<PlacesGrid
			v-else
			:places="places.items"
			:homeSet="settings.homeSet"
			:loading="places.loading"
			:hasMore="places.hasMore"
			@reachEnd="loadMore" />
		<ImportPlacesDialog
			v-if="importOpen"
			v-model:open="importOpen"
			:defaultCollectionId="collectionId ?? null"
			@imported="onPlacesImported" />
		<PlaceExportDialog
			v-if="exportOpen"
			v-model:open="exportOpen"
			mode="guide"
			:guideTitle="exportTitle"
			:guideDescription="collection?.description ?? null"
			:guideFilter="filter"
			:guidePlaces="places.items"
			:guideHasMore="places.hasMore"
			:guideFilterSummary="exportFilterSummary" />
	</NcAppContent>
</template>
