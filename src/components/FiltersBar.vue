<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PlaceFilter } from '../api/places.ts'
import type { PlaceSort } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, ref, watch } from 'vue'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import DriveTimeHint from './DriveTimeHint.vue'
import FilterSelect from './FilterSelect.vue'
import FiltersPopover from './FiltersPopover.vue'
import { useDebouncedFn } from '../composables/useDebouncedFn.ts'
import { sortChoices } from '../models/filterOptions.ts'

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

const searchText = ref(props.filter.search ?? '')
const emitSearch = useDebouncedFn((search: string) => change({ search: search === '' ? undefined : search }), SEARCH_DEBOUNCE_MS)

const sorts = computed(() => sortChoices().filter(({ sort }) => sort !== 'travel' || props.homeSet))
const sortOptions = computed(() => sorts.value.map(({ sort, label }) => ({ value: sort, label })))

// The search can also change from outside, e.g. when the filters are cleared.
watch(() => props.filter.search, (search) => {
	searchText.value = search ?? ''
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
		<div class="filters-bar__row">
			<NcTextField
				class="filters-bar__search"
				:modelValue="searchText"
				:label="t('tripbook', 'Search places')"
				trailingButtonIcon="close"
				:showTrailingButton="searchText !== ''"
				:trailingButtonLabel="t('tripbook', 'Clear search')"
				@update:modelValue="onSearch(String($event))"
				@trailingButtonClick="onSearch('')" />
			<FiltersPopover
				:filter="filter"
				:homeSet="homeSet"
				:collectionFixed="collectionFixed"
				@apply="change" />
			<FilterSelect
				class="filters-bar__sort"
				:modelValue="filter.sort ?? 'name'"
				:label="t('tripbook', 'Sort by')"
				:options="sortOptions"
				:clearable="false"
				@update:modelValue="changeSort" />
			<!-- Controls of the view under the filters, e.g. the card size of the grid. -->
			<slot name="view" />
		</div>
		<DriveTimeHint
			v-if="filter.maxDriveSeconds !== undefined && hiddenNoTravel > 0"
			:hiddenCount="hiddenNoTravel"
			@showHidden="change({ maxDriveSeconds: undefined })" />
	</div>
</template>

<style scoped lang="scss">
.filters-bar {
	padding: calc(var(--default-grid-baseline) * 3) calc(var(--default-grid-baseline) * 4);
	// Leaves room for the toggle of the navigation, which floats over the start of the content.
	padding-inline-start: calc(var(--default-clickable-area) + var(--default-grid-baseline) * 2);
}

.filters-bar__row {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: calc(var(--default-grid-baseline) * 3);
}

.filters-bar__search {
	flex: 1 1 calc(var(--default-grid-baseline) * 50);
	max-width: calc(var(--default-grid-baseline) * 80);
}

// Nested so that it outweighs the margin NcSelect sets on itself.
.filters-bar__row .filters-bar__sort {
	margin: 0;
	margin-inline-start: auto;
}
</style>
