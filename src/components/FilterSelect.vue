<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts" generic="T extends string | number">
import type { Option } from '../models/filterOptions.ts'

import NcSelect from '@nextcloud/vue/components/NcSelect'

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
		@update:modelValue="choose" />
</template>

<style scoped lang="scss">
.filter-select {
	min-width: calc(var(--default-grid-baseline) * 40);
}
</style>
