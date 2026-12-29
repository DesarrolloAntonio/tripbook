<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PlaceFilter } from '../api/places.ts'

import { mdiFilterVariant } from '@mdi/js'
import { computed, onMounted } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCounterBubble from '@nextcloud/vue/components/NcCounterBubble'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcPopover from '@nextcloud/vue/components/NcPopover'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import FilterSelect from './FilterSelect.vue'
import { n, t } from '../l10n.ts'
import { categoryFilterOptions, driveTimeOptions, ratingOptions, statusOptions } from '../models/filterOptions.ts'
import { countPopoverFilters } from '../models/placeQuery.ts'
import { useCategoriesStore } from '../stores/categories.ts'
import { useCollectionsStore } from '../stores/collections.ts'
import { useTagsStore } from '../stores/tags.ts'

const props = defineProps<{
	filter: PlaceFilter
	/** Drive times only make sense with a home. */
	homeSet: boolean
	/** A collection route fixes the collection, so it is not offered as a filter. */
	collectionFixed?: boolean
}>()

const emit = defineEmits<{
	apply: [change: Partial<PlaceFilter>]
}>()

const categories = useCategoriesStore()
const collections = useCollectionsStore()
const tags = useTagsStore()

const activeCount = computed(() => countPopoverFilters(props.filter))
const buttonLabel = computed(() => activeCount.value === 0
	? t('tripbook', 'Filters')
	: n('tripbook', 'Filters, %n active', 'Filters, %n active', activeCount.value))
const tagOptions = computed(() => tags.items.map(({ tag }) => tag))
const collectionOptions = computed(() => collections.sorted.map(({ id, name }) => ({ value: id, label: name })))

function applyTags(chosen: string[]): void {
	emit('apply', { tags: chosen.length > 0 ? chosen : undefined })
}

onMounted(() => tags.reload())
</script>

<template>
	<NcPopover popupRole="dialog" placement="bottom-start">
		<template #trigger="{ attrs }">
			<NcButton v-bind="attrs" class="filters-popover__trigger" :aria-label="buttonLabel">
				<template #icon>
					<NcIconSvgWrapper :path="mdiFilterVariant" />
				</template>
				{{ t('tripbook', 'Filters') }}
				<NcCounterBubble v-if="activeCount > 0" class="filters-popover__count" :count="activeCount" />
			</NcButton>
		</template>
		<div class="filters-popover" role="dialog" :aria-label="t('tripbook', 'Filters')">
			<FilterSelect
				:modelValue="filter.category"
				:label="t('tripbook', 'Category')"
				:options="categoryFilterOptions(categories.sorted)"
				@update:modelValue="emit('apply', { category: $event })" />
			<FilterSelect
				:modelValue="filter.status"
				:label="t('tripbook', 'Status')"
				:options="statusOptions()"
				@update:modelValue="emit('apply', { status: $event })" />
			<FilterSelect
				:modelValue="filter.minRating"
				:label="t('tripbook', 'Rating')"
				:options="ratingOptions()"
				@update:modelValue="emit('apply', { minRating: $event })" />
			<NcSelect
				class="filters-popover__tags"
				:modelValue="filter.tags ?? []"
				:options="tagOptions"
				multiple
				keepOpen
				:inputLabel="t('tripbook', 'Tags')"
				:placeholder="t('tripbook', 'Choose tags')"
				@update:modelValue="applyTags" />
			<FilterSelect
				v-if="!collectionFixed"
				:modelValue="filter.collection"
				:label="t('tripbook', 'Collection')"
				:options="collectionOptions"
				@update:modelValue="emit('apply', { collection: $event })" />
			<FilterSelect
				v-if="homeSet"
				:modelValue="filter.maxDriveSeconds"
				:label="t('tripbook', 'Max drive time')"
				:options="driveTimeOptions()"
				@update:modelValue="emit('apply', { maxDriveSeconds: $event })" />
		</div>
	</NcPopover>
</template>

<style scoped lang="scss">
.filters-popover {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding: calc(var(--default-grid-baseline) * 4);
	min-width: calc(var(--default-grid-baseline) * 70);
}

.filters-popover__trigger {
	flex-shrink: 0;
	white-space: nowrap;

	:deep(.button-vue__wrapper) {
		flex-wrap: nowrap;
		white-space: nowrap;
	}

	:deep(.button-vue__text) {
		display: inline-flex;
		align-items: center;
		flex-wrap: nowrap;
		white-space: nowrap;
	}
}

.filters-popover__count {
	flex-shrink: 0;
	margin-inline-start: calc(var(--default-grid-baseline) * 2);
}
</style>
