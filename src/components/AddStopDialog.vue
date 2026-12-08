<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { CreateStopFields, GeocodeResult, PlaceSummary } from '../api/types.ts'
import type { LatLon } from '../utils/geo.ts'

import { computed, ref, watch } from 'vue'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import LocationPicker from './LocationPicker.vue'
import { listPlaces } from '../api/places.ts'
import { useEscapeToClose } from '../composables/useEscapeToClose.ts'
import { t } from '../l10n.ts'
import { reportError } from '../reportError.ts'

const open = defineModel<boolean>('open', { required: true })

const props = defineProps<{
	initialDate?: string | null
	saving?: boolean
}>()

const emit = defineEmits<{
	add: [fields: CreateStopFields]
}>()

useEscapeToClose(open)

const MAX_NAME_LENGTH = 255
const PLACE_LIMIT = 200

const places = ref<PlaceSummary[]>([])
const place = ref<PlaceSummary | null>(null)
const name = ref('')
const date = ref('')
const note = ref('')
const latitude = ref<number | null>(null)
const longitude = ref<number | null>(null)

const placeOptions = computed(() => places.value.map((item) => ({ ...item, label: item.name })))
const valid = computed(() => place.value !== null || name.value.trim() !== '')

const buttons = computed(() => [
	{ label: t('tripbook', 'Cancel') },
	{
		label: t('tripbook', 'Add stop'),
		type: 'submit' as const,
		variant: 'primary' as const,
		disabled: !valid.value || props.saving,
	},
])

watch(open, async (isOpen) => {
	if (!isOpen) {
		return
	}
	place.value = null
	name.value = ''
	date.value = props.initialDate ?? ''
	note.value = ''
	latitude.value = null
	longitude.value = null
	if (places.value.length === 0) {
		try {
			places.value = (await listPlaces({ sort: 'name', order: 'asc' }, PLACE_LIMIT, 0)).items
		} catch (error) {
			reportError(t('tripbook', 'Could not load your places'), error)
		}
	}
}, { immediate: true })

function chooseGeocode(result: GeocodeResult): void {
	latitude.value = result.lat
	longitude.value = result.lon
	if (name.value.trim() === '') {
		name.value = result.label.split(',')[0]?.trim().slice(0, MAX_NAME_LENGTH) ?? ''
	}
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
	if (!valid.value) {
		return
	}
	const trimmedName = name.value.trim()
	const trimmedNote = note.value.trim()
	const coords = place.value === null && latitude.value !== null && longitude.value !== null
		? { latitude: latitude.value, longitude: longitude.value }
		: {}
	emit('add', {
		placeId: place.value?.id ?? null,
		name: trimmedName === '' ? null : trimmedName,
		date: date.value === '' ? null : date.value,
		note: trimmedNote === '' ? null : note.value,
		...coords,
	})
}
</script>

<template>
	<NcDialog
		v-model:open="open"
		:name="t('tripbook', 'Add stop')"
		size="normal"
		isForm
		:buttons="buttons"
		@submit="submit">
		<div class="add-stop">
			<NcSelect
				v-model="place"
				:options="placeOptions"
				:inputLabel="t('tripbook', 'Place')"
				:placeholder="t('tripbook', 'Choose a place (optional)')" />
			<NcTextField
				v-model="name"
				:label="t('tripbook', 'Name of the stop')"
				:placeholder="place?.name ?? ''"
				:maxlength="MAX_NAME_LENGTH"
				:required="place === null" />
			<label class="add-stop__date">
				<span>{{ t('tripbook', 'Date (optional)') }}</span>
				<input v-model="date" type="date">
			</label>
			<LocationPicker
				v-if="place === null"
				:latitude="latitude"
				:longitude="longitude"
				@choose="chooseGeocode"
				@pick="pickPoint"
				@clear="clearLocation" />
			<NcTextArea
				v-model="note"
				:label="t('tripbook', 'Stop note')"
				:rows="3"
				resize="vertical" />
		</div>
	</NcDialog>
</template>

<style scoped lang="scss">
.add-stop {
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
