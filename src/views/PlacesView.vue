<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { computed } from 'vue'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import ActiveFilterChips from '../components/ActiveFilterChips.vue'
import CollectionHeader from '../components/CollectionHeader.vue'
import EmptyState from '../components/EmptyState.vue'
import FiltersBar from '../components/FiltersBar.vue'
import PlacesGrid from '../components/PlacesGrid.vue'
import { usePlaceFilterEditing } from '../composables/usePlaceFilterEditing.ts'
import { useRoutePlaceQuery } from '../composables/useRoutePlaceQuery.ts'
import { activeFilterKeys, withoutFilter } from '../models/placeQuery.ts'
import { reportError } from '../reportError.ts'
import { useCollectionsStore } from '../stores/collections.ts'
import { usePlacesStore } from '../stores/places.ts'
import { useSettingsStore } from '../stores/settings.ts'

const places = usePlacesStore()
const collections = useCollectionsStore()
const settings = useSettingsStore()
const { filter, collectionId, collectionFixed, apply, clear } = usePlaceFilterEditing()
useRoutePlaceQuery()

const collection = computed(() => collectionId.value === undefined ? undefined : collections.find(collectionId.value))
const isEmpty = computed(() => places.loaded && places.items.length === 0)
const isFiltered = computed(() => activeFilterKeys(filter.value).length > 0)

async function loadMore(): Promise<void> {
	try {
		await places.loadPage(false)
	} catch (error) {
		reportError(t('tripbook', 'Could not load more places'), error)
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
			@update:filter="apply" />
		<ActiveFilterChips :filter="filter" @remove="apply(withoutFilter(filter, $event))" />
		<EmptyState v-if="isEmpty" :filtered="isFiltered" @clearFilters="clear" />
		<PlacesGrid
			v-else
			:places="places.items"
			:homeSet="settings.homeSet"
			:loading="places.loading"
			:hasMore="places.hasMore"
			@reachEnd="loadMore" />
	</NcAppContent>
</template>
