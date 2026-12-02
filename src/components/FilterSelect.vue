<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts" generic="T extends string | number">
import type { Option } from '../models/filterOptions.ts'

import NcSelect from '@nextcloud/vue/components/NcSelect'
import CategoryIcon from './CategoryIcon.vue'
import { BADGE_ICON_SIZE } from '../models/ui.ts'

/** The chosen value; `undefined` when nothing is chosen. */
const model = defineModel<T | undefined>()

defineProps<{
	label: string
	options: Option<T>[]
	clearable?: boolean
}>()

/** NcSelect reports a cleared choice as `null`. */
function choose(value: T | null): void {
	model.value = value ?? undefined
}
</script>

<template>
	<NcSelect
		class="filter-select"
		:modelValue="model ?? null"
		:options="options"
		:reduce="(option: Option<T>) => option.value"
		:inputLabel="label"
		:clearable="clearable ?? true"
		@update:modelValue="choose">
		<template #option="option">
			<span class="filter-select__option">
				<CategoryIcon v-if="option.look" :look="option.look" :size="BADGE_ICON_SIZE" />
				{{ option.label }}
			</span>
		</template>
		<template #selected-option="option">
			<span class="filter-select__option">
				<CategoryIcon v-if="option.look" :look="option.look" :size="BADGE_ICON_SIZE" />
				{{ option.label }}
			</span>
		</template>
	</NcSelect>
</template>

<style scoped lang="scss">
.filter-select {
	min-width: calc(var(--default-grid-baseline) * 40);

	&__option {
		display: inline-flex;
		align-items: center;
		gap: var(--default-grid-baseline);
	}
}
</style>

<style lang="scss">
// NcSelect mounts its open list on the body, under the layer of NcPopover (z-index 100000):
// the lists of the filters popover must open over it. Unscoped, as the list is not inside the
// component; an open list belongs on top of anything, so this holds for every select.
$over-popover: 100001;

.nc-select__dropdown.vs__dropdown-menu.vs__dropdown-menu--floating {
	--vs-dropdown-z-index: #{$over-popover};
}
</style>
