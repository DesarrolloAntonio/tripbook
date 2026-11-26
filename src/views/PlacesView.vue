<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import AllPlacesIcon from 'vue-material-design-icons/MapMarkerMultipleOutline.vue'
import { useRoutePlaceQuery } from '../composables/useRoutePlaceQuery.ts'
import { usePlacesStore } from '../stores/places.ts'

const places = usePlacesStore()
useRoutePlaceQuery()
</script>

<template>
	<NcAppContent :pageHeading="t('tripbook', 'Places')">
		<NcLoadingIcon v-if="!places.loaded" :size="64" class="places__loading" />
		<NcEmptyContent v-else-if="places.items.length === 0" :name="t('tripbook', 'No places')">
			<template #icon>
				<AllPlacesIcon />
			</template>
		</NcEmptyContent>
		<ul v-else class="places__list">
			<li v-for="place in places.items" :key="place.id">
				{{ place.name }}
			</li>
		</ul>
	</NcAppContent>
</template>

<style scoped lang="scss">
.places__loading {
	margin-top: calc(var(--default-grid-baseline) * 16);
}

.places__list {
	padding: calc(var(--default-grid-baseline) * 4);
}
</style>
