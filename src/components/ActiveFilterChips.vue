<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PlaceFilter } from '../api/places.ts'
import type { FilterKey } from '../models/placeQuery.ts'

import { t } from '@nextcloud/l10n'
import { computed } from 'vue'
import NcChip from '@nextcloud/vue/components/NcChip'
import { driveTimeLabel, ratingLabel, statusLabel } from '../models/filterOptions.ts'
import { activeFilterKeys } from '../models/placeQuery.ts'
import { useCategoriesStore } from '../stores/categories.ts'
import { useCollectionsStore } from '../stores/collections.ts'

const props = defineProps<{
	filter: PlaceFilter
}>()

defineEmits<{
	remove: [key: FilterKey]
}>()

const categories = useCategoriesStore()
const collections = useCollectionsStore()

/** The label of each active filter; a filter that is not set has none. */
const labels = computed((): Record<FilterKey, string | undefined> => {
	const { search, category, status, minRating, tag, collection, maxDriveSeconds } = props.filter
	return {
		search: search === undefined ? undefined : t('tripbook', '“{search}”', { search }),
		category: category === undefined ? undefined : categories.lookOf(category).plural,
		status: status === undefined ? undefined : statusLabel(status),
		minRating: minRating === undefined ? undefined : ratingLabel(minRating),
		tag,
		collection: collection === undefined ? undefined : collections.find(collection)?.name ?? t('tripbook', 'Collection'),
		maxDriveSeconds: maxDriveSeconds === undefined ? undefined : driveTimeLabel(maxDriveSeconds),
	}
})

const chips = computed(() => activeFilterKeys(props.filter).map((key) => ({ key, label: labels.value[key] ?? '' })))
</script>

<template>
	<ul v-if="chips.length > 0" class="active-filters" :aria-label="t('tripbook', 'Active filters')">
		<li v-for="chip in chips" :key="chip.key">
			<NcChip :text="chip.label" :ariaLabelClose="t('tripbook', 'Remove filter {filter}', { filter: chip.label })" @close="$emit('remove', chip.key)" />
		</li>
	</ul>
</template>

<style scoped lang="scss">
.active-filters {
	display: flex;
	flex-wrap: wrap;
	gap: calc(var(--default-grid-baseline) * 2);
	padding: 0 calc(var(--default-grid-baseline) * 4) calc(var(--default-grid-baseline) * 2);
	list-style: none;
}
</style>
