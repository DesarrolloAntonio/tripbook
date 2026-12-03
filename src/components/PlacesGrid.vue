<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PlaceSummary } from '../api/types.ts'

import { t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'
import PlaceCard from './PlaceCard.vue'
import PlaceCardSkeleton from './PlaceCardSkeleton.vue'
import { useCardSize } from '../composables/useCardSize.ts'
import { useIntersection } from '../composables/useIntersection.ts'
import { CARD_MIN_WIDTH_BASELINES } from '../models/cardSize.ts'

const props = defineProps<{
	places: PlaceSummary[]
	homeSet: boolean
	loading: boolean
	/** Whether more pages follow; the end of the grid then asks for them. */
	hasMore: boolean
}>()

const emit = defineEmits<{
	reachEnd: []
}>()

const SKELETON_COUNT = 6

const { size } = useCardSize()
const cardMinWidth = computed(() => `calc(var(--default-grid-baseline) * ${CARD_MIN_WIDTH_BASELINES[size.value]})`)

const end = ref<HTMLElement | null>(null)
// A page that leaves the end in view asks for the next one; a failed load does not retry by itself.
useIntersection(end, () => emit('reachEnd'), () => props.places.length)
</script>

<template>
	<div>
		<ul
			class="places-grid"
			:style="{ '--card-min-width': cardMinWidth }"
			:aria-busy="loading"
			:aria-label="t('tripbook', 'Places')">
			<li v-for="place in places" :key="place.id">
				<PlaceCard :place="place" :homeSet="homeSet" />
			</li>
			<template v-if="loading">
				<li v-for="index in SKELETON_COUNT" :key="`skeleton-${index}`">
					<PlaceCardSkeleton />
				</li>
			</template>
		</ul>
		<div v-if="hasMore" ref="end" class="places-grid__end" />
	</div>
</template>

<style scoped lang="scss">
.places-grid {
	display: grid;
	// Never wider than the grid itself, so that a large card still fits a phone.
	grid-template-columns: repeat(auto-fill, minmax(min(var(--card-min-width), 100%), 1fr));
	gap: calc(var(--default-grid-baseline) * 4);
	margin: 0;
	padding: calc(var(--default-grid-baseline) * 4);
	list-style: none;
}

.places-grid__end {
	height: 1px;
}
</style>
