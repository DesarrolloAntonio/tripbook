<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { CategoryKey, Collection } from '../api/types.ts'
import type { PlaceDraft } from '../models/placeDraft.ts'
import type { FieldErrors } from '../models/placeFieldErrors.ts'

import { t } from '@nextcloud/l10n'
import { computed } from 'vue'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import FilterSelect from './FilterSelect.vue'
import RatingInput from './RatingInput.vue'
import { categoryOptions } from '../models/filterOptions.ts'
import { useCategoriesStore } from '../stores/categories.ts'
import { useCollectionsStore } from '../stores/collections.ts'
import { useTagsStore } from '../stores/tags.ts'

/** Ids of the chosen collections. */
const collectionIds = defineModel<string[]>('collectionIds', { required: true })

const props = defineProps<{
	draft: PlaceDraft
	errors: FieldErrors
	collectionsEditable: boolean
}>()

const emit = defineEmits<{
	change: [patch: Partial<PlaceDraft>]
}>()

const categories = useCategoriesStore()
const collections = useCollectionsStore()
const tags = useTagsStore()

const tagOptions = computed(() => tags.items.map(({ tag }) => tag))
const chosenCollections = computed(() => collectionIds.value.flatMap((id) => collections.find(id) ?? []))

function changeCategory(category: CategoryKey | undefined): void {
	if (category !== undefined) {
		emit('change', { category })
	}
}

function chooseCollections(chosen: Collection[]): void {
	collectionIds.value = chosen.map((collection) => collection.id)
}
</script>

<template>
	<div class="place-form-organizing">
		<div class="place-form-organizing__row">
			<FilterSelect
				:modelValue="draft.category"
				:label="t('tripbook', 'Category')"
				:options="categoryOptions(categories.sorted)"
				:clearable="false"
				@update:modelValue="changeCategory" />
			<NcCheckboxRadioSwitch
				type="switch"
				:modelValue="draft.status === 'visited'"
				@update:modelValue="emit('change', { status: $event ? 'visited' : 'planned' })">
				{{ t('tripbook', 'Visited') }}
			</NcCheckboxRadioSwitch>
			<RatingInput :rating="draft.rating" @update:rating="emit('change', { rating: $event })" />
		</div>
		<NcSelect
			:modelValue="draft.tags"
			:options="tagOptions"
			multiple
			taggable
			pushTags
			:inputLabel="t('tripbook', 'Tags')"
			:placeholder="t('tripbook', 'Choose or type tags')"
			:error="Boolean(props.errors.tags)"
			:helperText="props.errors.tags"
			@update:modelValue="emit('change', { tags: $event })" />
		<NcSelect
			:modelValue="chosenCollections"
			:options="collections.sorted"
			label="name"
			multiple
			:inputLabel="t('tripbook', 'Collections')"
			:placeholder="t('tripbook', 'Add to collections')"
			:disabled="!collectionsEditable"
			:helperText="collectionsEditable ? '' : t('tripbook', 'The collections could not be loaded; change them later from the place details')"
			@update:modelValue="chooseCollections" />
	</div>
</template>

<style scoped lang="scss">
.place-form-organizing {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);

	&__row {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 4);
	}
}
</style>
