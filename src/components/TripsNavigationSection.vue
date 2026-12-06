<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import { onMounted, ref } from 'vue'
import NcAppNavigationCaption from '@nextcloud/vue/components/NcAppNavigationCaption'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import TripIcon from 'vue-material-design-icons/BagSuitcaseOutline.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import NewTripDialog from './NewTripDialog.vue'
import { ICON_SIZE } from '../models/ui.ts'
import { reportError } from '../reportError.ts'
import { RouteName } from '../routeNames.ts'
import { useTripsStore } from '../stores/trips.ts'

const trips = useTripsStore()
const creating = ref(false)

onMounted(async () => {
	try {
		await trips.load()
	} catch (error) {
		reportError(t('tripbook', 'Could not load the trips'), error)
	}
})
</script>

<template>
	<NcAppNavigationCaption :name="t('tripbook', 'Trips')" />
	<NcAppNavigationItem
		v-for="trip in trips.items"
		:key="trip.id"
		:name="trip.name"
		:to="{ name: RouteName.Trip, params: { tripId: trip.id } }">
		<template #icon>
			<TripIcon :size="ICON_SIZE" />
		</template>
	</NcAppNavigationItem>
	<li v-if="trips.items.length === 0" class="trips-hint">
		{{ t('tripbook', 'Create a trip from an album or a folder of photos') }}
	</li>
	<NcAppNavigationItem :name="t('tripbook', 'New trip')" @click="creating = true">
		<template #icon>
			<PlusIcon :size="ICON_SIZE" />
		</template>
	</NcAppNavigationItem>
	<NewTripDialog v-if="creating" v-model:open="creating" />
</template>

<style scoped lang="scss">
.trips-hint {
	padding: calc(var(--default-grid-baseline) * 2) calc(var(--default-grid-baseline) * 3);
	color: var(--color-text-maxcontrast);
}
</style>
