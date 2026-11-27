<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { LatLon } from '../utils/geo.ts'

import { t } from '@nextcloud/l10n'
import { computed, ref, watch } from 'vue'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { formatLatLon, parseLatLon } from '../utils/geo.ts'

const props = defineProps<{
	pin: LatLon | null
}>()

const emit = defineEmits<{
	pick: [point: LatLon]
	clear: []
}>()

const shownText = computed(() => props.pin === null ? '' : formatLatLon(props.pin))
const text = ref(shownText.value)
const invalid = ref(false)

// A pin chosen on the map or by the search shows here too.
watch(shownText, (shown) => {
	text.value = shown
	invalid.value = false
})

/** Typed (or pasted) coordinates take effect on Enter or when leaving the field. */
function apply(): void {
	if (text.value === shownText.value) {
		return
	}
	if (text.value.trim() === '') {
		emit('clear')
		return
	}
	const point = parseLatLon(text.value)
	invalid.value = point === null
	if (point !== null) {
		emit('pick', point)
	}
}
</script>

<template>
	<NcTextField
		v-model="text"
		:label="t('tripbook', 'Coordinates (latitude, longitude)')"
		:placeholder="t('tripbook', 'For example: 48.8584, 2.2945')"
		:error="invalid"
		:helperText="invalid ? t('tripbook', 'Enter a latitude from -90 to 90 and a longitude from -180 to 180, separated by a comma') : ''"
		@change="apply"
		@keydown.enter.prevent="apply" />
</template>
