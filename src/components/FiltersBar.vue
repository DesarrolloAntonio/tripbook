<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PlaceFilter } from '../api/places.ts'
import type { PlaceSort } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, onMounted, ref, watch } from 'vue'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import DriveTimeFilter from './DriveTimeFilter.vue'
import FilterSelect from './FilterSelect.vue'
import { useDebouncedFn } from '../composables/useDebouncedFn.ts'
import { categoryOptions, ratingOptions, sortChoices, statusOptions } from '../models/filterOptions.ts'
import { reportError } from '../reportError.ts'
import { useCollectionsStore } from '../stores/collections.ts'
import { useTagsStore } from '../stores/tags.ts'

const props = defineProps<{
	filter: PlaceFilter
	/** Drive times only make sense with a home. */
	homeSet: boolean
	hiddenNoTravel: number
	/** A collection route fixes the collection, so it is not offered as a filter. */
	collectionFixed?: boolean
}>()

const emit = defineEmits<{
	'update:filter': [filter: PlaceFilter]
}>()

const SEARCH_DEBOUNCE_MS = 300

const collections = useCollectionsStore()
const tags = useTagsStore()

const searchText = ref(props.filter.search ?? '')
const emitSearch = useDebouncedFn((search: string) => change({ search: search === '' ? undefined : search }), SEARCH_DEBOUNCE_MS)

const tagOptions = computed(() => tags.items.map(({ tag }) => ({ value: tag, label: tag })))
const collectionOptions = computed(() => collections.sorted.map(({ id, name }) => ({ value: id, label: name })))
const sorts = computed(() => sortChoices().filter(({ sort }) => sort !== 'travel' || props.homeSet))
const sortOptions = computed(() => sorts.value.map(({ sort, label }) => ({ value: sort, label })))

// The search can also change from outside, e.g. when the filters are cleared.
watch(() => props.filter.search, (search) => {
	searchText.value = search ?? ''
})

onMounted(async () => {
	try {
		await tags.load()
	} catch (error) {
		reportError(t('tripbook', 'Could not load the tags'), error)
	}
})

function change(patch: Partial<PlaceFilter>): void {
	emit('update:filter', { ...props.filter, ...patch })
}

function onSearch(search: string): void {
	searchText.value = search
	emitSearch(search)
}

/** Choosing a sort also sets the order that suits it. */
function changeSort(sort: PlaceSort | undefined): void {
	const choice = sorts.value.find((candidate) => candidate.sort === sort)
	change({ sort: choice?.sort, order: choice?.order })
}
</script>

<template>
	<div class="filters-bar">
		<NcTextField
			class="filters-bar__search"
			:modelValue="searchText"
			:label="t('tripbook', 'Search places')"
			trailingButtonIcon="close"
			:showTrailingButton="searchText !== ''"
			:trailingButtonLabel="t('tripbook', 'Clear search')"
			@update:modelValue="onSearch(String($event))"
			@trailingButtonClick="onSearch('')" />
		<FilterSelect
			:modelValue="filter.category"
			:label="t('tripbook', 'Category')"
			:options="categoryOptions()"
			@update:modelValue="change({ category: $event })" />
		<FilterSelect
			:modelValue="filter.status"
			:label="t('tripbook', 'Status')"
			:options="statusOptions()"
			@update:modelValue="change({ status: $event })" />
		<FilterSelect
			:modelValue="filter.minRating"
			:label="t('tripbook', 'Rating')"
			:options="ratingOptions()"
			@update:modelValue="change({ minRating: $event })" />
		<FilterSelect
			:modelValue="filter.tag"
			:label="t('tripbook', 'Tag')"
			:options="tagOptions"
			@update:modelValue="change({ tag: $event })" />
		<FilterSelect
			v-if="!collectionFixed"
			:modelValue="filter.collection"
			:label="t('tripbook', 'Collection')"
			:options="collectionOptions"
			@update:modelValue="change({ collection: $event })" />
		<DriveTimeFilter
			v-if="homeSet"
			:modelValue="filter.maxDriveSeconds"
			:hiddenCount="hiddenNoTravel"
			@update:modelValue="change({ maxDriveSeconds: $event })"
			@showHidden="change({ maxDriveSeconds: undefined })" />
		<FilterSelect
			:modelValue="filter.sort ?? 'name'"
			:label="t('tripbook', 'Sort by')"
			:options="sortOptions"
			:clearable="false"
			@update:modelValue="changeSort" />
	</div>
</template>

<style scoped lang="scss">
.filters-bar {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: calc(var(--default-grid-baseline) * 3);
	padding: calc(var(--default-grid-baseline) * 3) calc(var(--default-grid-baseline) * 4);
	// Leaves room for the toggle of the navigation, which floats over the start of the content.
	padding-inline-start: calc(var(--default-clickable-area) + var(--default-grid-baseline) * 2);
}

.filters-bar__search {
	flex: 1 1 calc(var(--default-grid-baseline) * 50);
	max-width: calc(var(--default-grid-baseline) * 80);
}
</style>
