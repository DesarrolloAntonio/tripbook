<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Place, PlaceStatus, PlaceTravel } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed } from 'vue'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import CarIcon from 'vue-material-design-icons/Car.vue'
import MapMarkerIcon from 'vue-material-design-icons/MapMarkerOutline.vue'
import RatingInput from './RatingInput.vue'
import { ICON_SIZE } from '../models/ui.ts'
import { useSettingsStore } from '../stores/settings.ts'
import { travelText } from '../utils/formatTravel.ts'

const props = defineProps<{
	place: Place
	travel: PlaceTravel | null
}>()

const emit = defineEmits<{
	'update:status': [status: PlaceStatus]
	'update:rating': [rating: number | null]
}>()

const settings = useSettingsStore()

const drive = computed(() => props.place.latitude === null ? null : travelText(props.travel, settings.homeSet))
const isVisited = computed(() => props.place.status === 'visited')
</script>

<template>
	<div class="place-facts">
		<p v-if="place.locationText" class="place-facts__fact place-facts__location">
			<MapMarkerIcon :size="ICON_SIZE" />
			{{ place.locationText }}
		</p>
		<p v-if="drive" class="place-facts__fact">
			<CarIcon :size="ICON_SIZE" />
			{{ drive }}
		</p>
		<div class="place-facts__edit">
			<RatingInput :rating="place.rating" @update:rating="emit('update:rating', $event)" />
			<NcCheckboxRadioSwitch
				type="switch"
				:modelValue="isVisited"
				@update:modelValue="emit('update:status', $event ? 'visited' : 'planned')">
				{{ t('tripbook', 'Visited') }}
			</NcCheckboxRadioSwitch>
		</div>
	</div>
</template>

<style scoped lang="scss">
.place-facts {
	display: flex;
	flex-direction: column;
	gap: var(--default-grid-baseline);

	&__fact {
		display: flex;
		align-items: center;
		gap: var(--default-grid-baseline);
		margin: 0;
	}

	&__location {
		font-weight: bold;
	}

	&__edit {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: var(--default-grid-baseline);
	}
}
</style>
