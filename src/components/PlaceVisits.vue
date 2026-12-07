<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PlaceVisit } from '../api/types.ts'

import { toRef } from 'vue'
import TripIcon from 'vue-material-design-icons/BagSuitcaseOutline.vue'
import { usePlaceVisits } from '../composables/usePlaceVisits.ts'
import { t } from '../l10n.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { RouteName } from '../routeNames.ts'
import { formatTripRange } from '../utils/formatTripDates.ts'

const props = defineProps<{
	placeId: string
}>()

const { visits } = usePlaceVisits(toRef(props, 'placeId'))

/** "Visited on Iceland, Aug 12, 2026"; without the date when the stop has none. */
function label(visit: PlaceVisit): string {
	return visit.date === null
		? t('tripbook', 'Visited on {trip}', { trip: visit.tripName })
		: t('tripbook', 'Visited on {trip}, {date}', { trip: visit.tripName, date: formatTripRange({ start: visit.date, end: visit.date }) })
}
</script>

<template>
	<ul v-if="visits.length > 0" class="place-visits">
		<li v-for="visit in visits" :key="visit.stopId">
			<RouterLink class="place-visits__visit" :to="{ name: RouteName.Trip, params: { tripId: visit.tripId } }">
				<TripIcon :size="ICON_SIZE" />
				{{ label(visit) }}
			</RouterLink>
		</li>
	</ul>
</template>

<style scoped lang="scss">
.place-visits {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);

	&__visit {
		display: flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);

		&:hover,
		&:focus-visible {
			text-decoration: underline;
		}
	}
}
</style>
