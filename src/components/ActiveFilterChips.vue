<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PlaceFilter } from '../api/places.ts'
import type { FilterKey } from '../models/placeQuery.ts'

import { computed } from 'vue'
import NcChip from '@nextcloud/vue/components/NcChip'
import { t } from '../l10n.ts'
import { driveTimeLabel, ratingLabel, statusLabel } from '../models/filterOptions.ts'
import { activeFilterKeys } from '../models/placeQuery.ts'
import { useCategoriesStore } from '../stores/categories.ts'
import { useCollectionsStore } from '../stores/collections.ts'

const props = defineProps<{
	filter: PlaceFilter
}>()

defineEmits<{
	remove: [key: FilterKey, value?: string]
}>()

const categories = useCategoriesStore()
const collections = useCollectionsStore()

interface FilterChip {
	id: string
	key: FilterKey
	value?: string
	label: string
}

const chips = computed((): FilterChip[] => {
	const { search, category, status, minRating, tags, collection, maxDriveSeconds } = props.filter
	const result: FilterChip[] = []
	for (const key of activeFilterKeys(props.filter)) {
		if (key === 'tags') {
			for (const tag of tags ?? []) {
				result.push({ id: `tag:${tag}`, key: 'tags', value: tag, label: tag })
			}
			continue
		}
		const label = (() => {
			switch (key) {
				case 'search': return search === undefined ? '' : t('tripbook', '“{search}”', { search })
				case 'category': return category === undefined ? '' : categories.lookOf(category).plural
				case 'status': return status === undefined ? '' : statusLabel(status)
				case 'minRating': return minRating === undefined ? '' : ratingLabel(minRating)
				case 'collection': return collection === undefined ? '' : collections.find(collection)?.name ?? t('tripbook', 'Collection')
				case 'maxDriveSeconds': return maxDriveSeconds === undefined ? '' : driveTimeLabel(maxDriveSeconds)
			}
		})()
		result.push({ id: key, key, label })
	}
	return result
})
</script>

<template>
	<ul v-if="chips.length > 0" class="active-filters" :aria-label="t('tripbook', 'Active filters')">
		<li v-for="chip in chips" :key="chip.id">
			<NcChip
				:text="chip.label"
				:ariaLabelClose="t('tripbook', 'Remove filter {filter}', { filter: chip.label })"
				@close="chip.value !== undefined ? $emit('remove', chip.key, chip.value) : $emit('remove', chip.key)" />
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
