<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Category } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import PencilIcon from 'vue-material-design-icons/PencilOutline.vue'
import DeleteIcon from 'vue-material-design-icons/TrashCanOutline.vue'
import CategoryEditDialog from './CategoryEditDialog.vue'
import CategoryIcon from './CategoryIcon.vue'
import FilterNavigationItem from './FilterNavigationItem.vue'
import { useCategoryEditing } from '../composables/useCategoryEditing.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { useCategoriesStore } from '../stores/categories.ts'

const props = defineProps<{
	category: Category
	count?: number
}>()

const categories = useCategoriesStore()
const { remove } = useCategoryEditing()
const editing = ref(false)
const confirmingDelete = ref(false)

const deleteButtons = computed(() => [
	{ label: t('tripbook', 'Cancel') },
	{ label: t('tripbook', 'Delete category'), variant: 'error' as const, callback: () => remove(props.category) },
])
</script>

<template>
	<FilterNavigationItem :name="props.category.name" :filter="{ category: props.category.id }" :count="props.count">
		<template #icon>
			<CategoryIcon :look="categories.lookOf(props.category.id)" />
		</template>
		<template #actions>
			<NcActionButton closeAfterClick @click="editing = true">
				<template #icon>
					<PencilIcon :size="ICON_SIZE" />
				</template>
				{{ t('tripbook', 'Edit') }}
			</NcActionButton>
			<NcActionButton closeAfterClick @click="confirmingDelete = true">
				<template #icon>
					<DeleteIcon :size="ICON_SIZE" />
				</template>
				{{ t('tripbook', 'Delete') }}
			</NcActionButton>
		</template>
	</FilterNavigationItem>
	<CategoryEditDialog v-if="editing" v-model:open="editing" :category="props.category" />
	<NcDialog
		v-model:open="confirmingDelete"
		:name="t('tripbook', 'Delete category “{name}”?', { name: props.category.name })"
		:message="t('tripbook', 'Its places move to General.')"
		:buttons="deleteButtons" />
</template>
