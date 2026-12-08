<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { GeocodeResult, Stop, UpdateStopFields } from '../api/types.ts'
import type { LatLon } from '../utils/geo.ts'

import { computed, ref, watch } from 'vue'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import LocationPicker from './LocationPicker.vue'
import { useEscapeToClose } from '../composables/useEscapeToClose.ts'
import { t } from '../l10n.ts'

const open = defineModel<boolean>('open', { required: true })

const props = defineProps<{
	stop: Stop | null
	/** True when the stop has photos whose timestamps already decide its day. */
	hasPhotos?: boolean
	saving?: boolean
}>()

const emit = defineEmits<{
	save: [stopId: string, fields: UpdateStopFields]
}>()

useEscapeToClose(open)

const date = ref('')
const latitude = ref<number | null>(null)
const longitude = ref<number | null>(null)

const buttons = computed(() => [
	{ label: t('tripbook', 'Cancel') },
	{
		label: t('tripbook', 'Save'),
		type: 'submit' as const,
		variant: 'primary' as const,
		disabled: props.stop === null || props.saving,
	},
])

watch([open, () => props.stop], ([isOpen, stop]) => {
	if (!isOpen || stop === null) {
		return
	}
	date.value = stop.date ?? ''
	latitude.value = stop.latitude
	longitude.value = stop.longitude
}, { immediate: true })

function chooseGeocode(result: GeocodeResult): void {
	latitude.value = result.lat
	longitude.value = result.lon
}

function pickPoint(point: LatLon): void {
	latitude.value = point.lat
	longitude.value = point.lon
}

function clearLocation(): void {
	latitude.value = null
	longitude.value = null
}

function submit(): void {
	if (props.stop === null) {
		return
	}
	const fields: UpdateStopFields = {
		latitude: latitude.value,
		longitude: longitude.value,
	}
	if (!props.hasPhotos) {
		fields.date = date.value === '' ? null : date.value
	}
	emit('save', props.stop.id, fields)
}
</script>

<template>
	<NcDialog
		v-model:open="open"
		:name="t('tripbook', 'Edit stop')"
		size="normal"
		isForm
		:buttons="buttons"
		@submit="submit">
		<div class="edit-stop">
			<label v-if="!props.hasPhotos" class="edit-stop__date">
				<span>{{ t('tripbook', 'Date (optional)') }}</span>
				<input v-model="date" type="date">
			</label>
			<LocationPicker
				:latitude="latitude"
				:longitude="longitude"
				@choose="chooseGeocode"
				@pick="pickPoint"
				@clear="clearLocation" />
		</div>
	</NcDialog>
</template>

<style scoped lang="scss">
.edit-stop {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding-bottom: calc(var(--default-grid-baseline) * 2);

	&__date {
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
}
</style>
