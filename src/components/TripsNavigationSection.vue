<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import NcAppNavigationCaption from '@nextcloud/vue/components/NcAppNavigationCaption'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcCounterBubble from '@nextcloud/vue/components/NcCounterBubble'
import TripIcon from 'vue-material-design-icons/BagSuitcaseOutline.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import AllTripsIcon from 'vue-material-design-icons/ViewGridOutline.vue'
import NewTripDialog from './NewTripDialog.vue'
import { t } from '../l10n.ts'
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
		:name="t('tripbook', 'All trips')"
		:to="{ name: RouteName.Trips }">
		<template #icon>
			<AllTripsIcon :size="ICON_SIZE" />
		</template>
		<template v-if="trips.items.length > 0" #counter>
			<NcCounterBubble :count="trips.items.length" />
		</template>
	</NcAppNavigationItem>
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
