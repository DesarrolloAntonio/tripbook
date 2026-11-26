<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { n, t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import FilterSelect from './FilterSelect.vue'
import { driveTimeOptions } from '../models/filterOptions.ts'

const maxSeconds = defineModel<number | undefined>()

defineProps<{
	/** Places the filter hides only because their drive time is not known (yet). */
	hiddenCount: number
}>()

defineEmits<{
	showHidden: []
}>()

</script>

<template>
	<div class="drive-time-filter">
		<FilterSelect v-model="maxSeconds" :label="t('tripbook', 'Max drive time')" :options="driveTimeOptions()" />
		<p v-if="maxSeconds !== undefined && hiddenCount > 0" class="drive-time-filter__hint">
			{{ n('tripbook', '{n} place without a drive time is hidden', '{n} places without a drive time are hidden', hiddenCount, { n: hiddenCount }) }}
			<NcButton variant="tertiary" @click="$emit('showHidden')">
				{{ t('tripbook', 'Show them') }}
			</NcButton>
		</p>
	</div>
</template>

<style scoped lang="scss">
.drive-time-filter__hint {
	color: var(--color-text-maxcontrast);
}
</style>
