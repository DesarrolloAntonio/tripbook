<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { n, t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'

defineProps<{
	/** Places the drive time filter hides only because their drive time is not known (yet). */
	hiddenCount: number
}>()

defineEmits<{
	showHidden: []
}>()
</script>

<template>
	<p class="drive-time-hint">
		{{ n('tripbook', '{n} place without a drive time is hidden', '{n} places without a drive time are hidden', hiddenCount, { n: hiddenCount }) }}
		<NcButton variant="tertiary" @click="$emit('showHidden')">
			{{ t('tripbook', 'Show them') }}
		</NcButton>
	</p>
</template>

<style scoped lang="scss">
.drive-time-hint {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	padding: 0 calc(var(--default-grid-baseline) * 4);
	color: var(--color-text-maxcontrast);
}
</style>
