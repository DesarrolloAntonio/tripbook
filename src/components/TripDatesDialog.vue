<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripRange } from '../models/trip.ts'

import { computed, ref, watch } from 'vue'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import { useEscapeToClose } from '../composables/useEscapeToClose.ts'
import { t } from '../l10n.ts'
import { formatTripRange } from '../utils/formatTripDates.ts'

const open = defineModel<boolean>('open', { required: true })

const props = defineProps<{
	startDate: string | null
	endDate: string | null
	/** Dates inferred automatically from photos/stops when no explicit dates are set. */
	inferredRange?: TripRange | null
	saving?: boolean
}>()

const emit = defineEmits<{
	save: [startDate: string | null, endDate: string | null]
}>()

useEscapeToClose(open)

const start = ref('')
const end = ref('')

const invalidRange = computed(() => start.value !== '' && end.value !== '' && end.value < start.value)
const automaticLabel = computed(() => {
	if (props.startDate !== null || props.endDate !== null || props.inferredRange === null || props.inferredRange === undefined) {
		return null
	}
	return formatTripRange(props.inferredRange)
})

const buttons = computed(() => {
	const clear = props.startDate !== null || props.endDate !== null
		? [{
				label: t('tripbook', 'Clear dates'),
				variant: 'tertiary' as const,
				disabled: props.saving,
				callback: () => emit('save', null, null),
			}]
		: []
	return [
		...clear,
		{ label: t('tripbook', 'Cancel') },
		{
			label: t('tripbook', 'Save'),
			type: 'submit' as const,
			variant: 'primary' as const,
			disabled: invalidRange.value || props.saving,
		},
	]
})

watch(open, (isOpen) => {
	if (isOpen) {
		start.value = props.startDate ?? ''
		end.value = props.endDate ?? ''
	}
}, { immediate: true })

function submit(): void {
	if (invalidRange.value) {
		return
	}
	emit('save', start.value === '' ? null : start.value, end.value === '' ? null : end.value)
}
</script>

<template>
	<NcDialog
		v-model:open="open"
		:name="t('tripbook', 'Trip dates')"
		isForm
		:buttons="buttons"
		@submit="submit">
		<div class="trip-dates">
			<p v-if="automaticLabel" class="trip-dates__hint">
				{{ t('tripbook', 'Currently automatic from photos: {range}. Leave blank to keep automatic dates.', { range: automaticLabel }) }}
			</p>
			<div class="trip-dates__row">
				<label class="trip-dates__field">
					<span>{{ t('tripbook', 'Start date') }}</span>
					<input v-model="start" type="date">
				</label>
				<label class="trip-dates__field">
					<span>{{ t('tripbook', 'End date') }}</span>
					<input v-model="end" type="date" :min="start || undefined">
				</label>
			</div>
			<p v-if="invalidRange" class="trip-dates__error" role="alert">
				{{ t('tripbook', 'End date cannot be before start date.') }}
			</p>
		</div>
	</NcDialog>
</template>

<style scoped lang="scss">
.trip-dates {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	padding-bottom: calc(var(--default-grid-baseline) * 2);

	&__row {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
		gap: calc(var(--default-grid-baseline) * 3);
	}

	&__field {
		display: flex;
		flex-direction: column;
		gap: var(--default-grid-baseline);

		input {
			width: 100%;
			min-height: var(--default-clickable-area);
			padding: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 2);
			border: 2px solid var(--color-border-maxcontrast);
			border-radius: var(--border-radius-element);
			background: var(--color-main-background);
			color: var(--color-main-text);
		}
	}

	&__hint {
		margin: 0;
		color: var(--color-text-maxcontrast);
	}

	&__error {
		margin: 0;
		color: var(--color-error-text);
	}
}
</style>
