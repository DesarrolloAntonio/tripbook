<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripFilter } from '../models/tripsFilter.ts'

import { computed, onMounted, ref } from 'vue'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import TripIcon from 'vue-material-design-icons/BagSuitcaseOutline.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import NewTripDialog from '../components/NewTripDialog.vue'
import TripCard from '../components/TripCard.vue'
import { n, t } from '../l10n.ts'
import { countByTripFilter, filterTrips } from '../models/tripsFilter.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { reportError } from '../reportError.ts'
import { useTripsStore } from '../stores/trips.ts'

const trips = useTripsStore()
const activeFilter = ref<TripFilter>('all')
const search = ref('')
const creating = ref(false)

const counts = computed(() => countByTripFilter(trips.items))
const visibleTrips = computed(() => filterTrips(trips.items, activeFilter.value, search.value))
const isFiltered = computed(() => activeFilter.value !== 'all' || search.value.trim() !== '')

const filterPills = computed<Array<{ id: TripFilter, label: string, count: number }>>(() => [
	{ id: 'all', label: t('tripbook', 'All'), count: counts.value.all },
	{ id: 'planned', label: t('tripbook', 'Planned'), count: counts.value.planned },
	{ id: 'photos', label: t('tripbook', 'With photos'), count: counts.value.photos },
	{ id: 'shared', label: t('tripbook', 'Shared'), count: counts.value.shared },
])

onMounted(async () => {
	try {
		await trips.load()
	} catch (error) {
		reportError(t('tripbook', 'Could not load the trips'), error)
	}
})

function resetFilters(): void {
	activeFilter.value = 'all'
	search.value = ''
}
</script>

<template>
	<NcAppContent :pageHeading="t('tripbook', 'Trips')">
		<div class="trips-view">
			<header class="trips-view__header">
				<div class="trips-view__title">
					<h2>{{ t('tripbook', 'Trips') }}</h2>
					<p v-if="trips.items.length > 0" class="trips-view__subtitle">
						{{ n('tripbook', '%n trip', '%n trips', trips.items.length) }}
					</p>
				</div>
				<NcButton variant="primary" @click="creating = true">
					<template #icon>
						<PlusIcon :size="ICON_SIZE" />
					</template>
					{{ t('tripbook', 'New trip') }}
				</NcButton>
			</header>

			<div v-if="trips.items.length > 0" class="trips-view__controls">
				<div class="trips-view__filters" role="group" :aria-label="t('tripbook', 'Filter trips')">
					<button
						v-for="pill in filterPills"
						:key="pill.id"
						type="button"
						class="trips-view__pill"
						:class="{ 'trips-view__pill--active': activeFilter === pill.id }"
						:aria-pressed="activeFilter === pill.id"
						@click="activeFilter = pill.id">
						<span>{{ pill.label }}</span>
						<span class="trips-view__pill-count">{{ pill.count }}</span>
					</button>
				</div>

				<NcTextField
					v-if="trips.items.length > 3 || search !== ''"
					class="trips-view__search"
					:modelValue="search"
					:label="t('tripbook', 'Search trips')"
					trailingButtonIcon="close"
					:showTrailingButton="search !== ''"
					:trailingButtonLabel="t('tripbook', 'Clear search')"
					@update:modelValue="search = String($event)"
					@trailingButtonClick="search = ''" />
			</div>

			<NcEmptyContent
				v-if="trips.loaded && trips.items.length === 0"
				:name="t('tripbook', 'No trips yet')"
				:description="t('tripbook', 'Plan an upcoming trip or create one from an album or a folder of photos')">
				<template #icon>
					<TripIcon :size="48" />
				</template>
				<template #action>
					<NcButton variant="primary" @click="creating = true">
						<template #icon>
							<PlusIcon :size="ICON_SIZE" />
						</template>
						{{ t('tripbook', 'New trip') }}
					</NcButton>
				</template>
			</NcEmptyContent>

			<NcEmptyContent
				v-else-if="trips.loaded && visibleTrips.length === 0 && isFiltered"
				:name="t('tripbook', 'No matching trips')"
				:description="t('tripbook', 'Try another filter or clear your search')">
				<template #icon>
					<TripIcon :size="48" />
				</template>
				<template #action>
					<NcButton @click="resetFilters">
						{{ t('tripbook', 'Reset filters') }}
					</NcButton>
				</template>
			</NcEmptyContent>

			<ul v-else-if="visibleTrips.length > 0" class="trips-view__grid" :aria-label="t('tripbook', 'Trips')">
				<li v-for="trip in visibleTrips" :key="trip.id">
					<TripCard :trip="trip" />
				</li>
			</ul>
		</div>

		<NewTripDialog v-if="creating" v-model:open="creating" />
	</NcAppContent>
</template>

<style scoped lang="scss">
.trips-view {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 4);
	padding: calc(var(--default-grid-baseline) * 4);

	&__header {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: calc(var(--default-grid-baseline) * 3);
		// Leaves room for the toggle of the navigation, which floats over the start of the content.
		padding-inline-start: calc(var(--default-clickable-area) + var(--default-grid-baseline) * 2);
	}

	&__title {
		display: flex;
		flex-wrap: wrap;
		align-items: baseline;
		gap: calc(var(--default-grid-baseline) * 2);

		h2 {
			margin: 0;
		}
	}

	&__subtitle {
		margin: 0;
		color: var(--color-text-maxcontrast);
	}

	&__controls {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: calc(var(--default-grid-baseline) * 3);
	}

	&__filters {
		display: flex;
		flex-wrap: wrap;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__pill {
		display: inline-flex;
		align-items: center;
		gap: var(--default-grid-baseline);
		min-height: 36px;
		padding: 0 calc(var(--default-grid-baseline) * 3);
		border: 1px solid var(--color-border-dark);
		border-radius: var(--border-radius-pill);
		background-color: var(--color-main-background);
		color: var(--color-main-text);
		font: inherit;
		font-size: var(--font-size-small);
		cursor: pointer;

		&:hover {
			background-color: var(--color-background-hover);
		}

		&--active {
			border-color: var(--color-primary-element);
			background-color: var(--color-primary-element);
			color: var(--color-primary-element-text);
			font-weight: 600;

			&:hover {
				background-color: var(--color-primary-element-hover);
			}
		}
	}

	&__pill-count {
		opacity: 0.8;
	}

	&__search {
		width: min(280px, 100%);
	}

	&__grid {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(min(280px, 100%), 1fr));
		gap: calc(var(--default-grid-baseline) * 4);
		margin: 0;
		padding: 0;
		list-style: none;
	}
}
</style>
