<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Category } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import CategoryStylePicker from './CategoryStylePicker.vue'
import { useCategoryEditing } from '../composables/useCategoryEditing.ts'
import { MAX_CATEGORY_NAME_LENGTH } from '../models/category.ts'
import { categoryColorLabel, categoryIconLabel } from '../models/categoryStyleLabels.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { CUSTOM_CATEGORY_ICONS, customIconPath } from '../utils/categoryIcons.ts'
import { CATEGORY_COLORS, categoryCssColor } from '../utils/mapColors.ts'

const open = defineModel<boolean>('open', { required: true })

const props = defineProps<{
	category: Category
}>()

const { change } = useCategoryEditing()

const name = ref(props.category.name)
const icon = ref(props.category.icon)
const color = ref(props.category.color)

const iconChoices = CUSTOM_CATEGORY_ICONS.map((key) => ({ key, label: categoryIconLabel(key) }))
const colorChoices = CATEGORY_COLORS.map((key) => ({ key, label: categoryColorLabel(key) }))

const buttons = computed(() => [
	{ label: t('tripbook', 'Cancel') },
	{ label: t('tripbook', 'Save'), type: 'submit' as const, variant: 'primary' as const, disabled: name.value.trim() === '' },
])

/** Also reached with Enter in the name; a failure is reported, and the dialog closes either way. */
async function save(): Promise<void> {
	await change(props.category, { name: name.value.trim(), icon: icon.value, color: color.value })
	open.value = false
}
</script>

<template>
	<NcDialog
		v-model:open="open"
		:name="t('tripbook', 'Edit category')"
		isForm
		:buttons="buttons"
		@submit="save">
		<div class="category-edit">
			<NcTextField
				v-model="name"
				:label="t('tripbook', 'Name')"
				:maxlength="MAX_CATEGORY_NAME_LENGTH"
				required />
			<CategoryStylePicker
				v-slot="{ choice }"
				v-model="icon"
				:legend="t('tripbook', 'Icon')"
				name="category-icon"
				:choices="iconChoices">
				<NcIconSvgWrapper :path="customIconPath(choice)" :size="ICON_SIZE" :style="{ color: categoryCssColor(color) }" />
			</CategoryStylePicker>
			<CategoryStylePicker
				v-slot="{ choice }"
				v-model="color"
				:legend="t('tripbook', 'Color')"
				name="category-color"
				:choices="colorChoices">
				<span class="category-edit__swatch" :style="{ backgroundColor: categoryCssColor(choice) }" />
			</CategoryStylePicker>
		</div>
	</NcDialog>
</template>

<style scoped lang="scss">
.category-edit {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 4);
	padding-bottom: calc(var(--default-grid-baseline) * 2);

	&__swatch {
		width: calc(var(--default-grid-baseline) * 6);
		height: calc(var(--default-grid-baseline) * 6);
		border-radius: 50%;
	}
}
</style>
