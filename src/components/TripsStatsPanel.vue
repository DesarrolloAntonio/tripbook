<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripsMapEntry, TripsStats, TripStatItem, TripSummary } from '../api/types.ts'
import type { TopTripSort } from '../models/tripStats.ts'

import { computed, ref } from 'vue'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import TripIcon from 'vue-material-design-icons/BagSuitcaseOutline.vue'
import CalendarIcon from 'vue-material-design-icons/CalendarRangeOutline.vue'
import CameraIcon from 'vue-material-design-icons/CameraOutline.vue'
import CompassIcon from 'vue-material-design-icons/CompassOutline.vue'
import VisitedPlaceIcon from 'vue-material-design-icons/MapMarkerCheckOutline.vue'
import RouteIcon from 'vue-material-design-icons/MapMarkerPath.vue'
import TrophyIcon from 'vue-material-design-icons/TrophyOutline.vue'
import TripsOverviewMap from './TripsOverviewMap.vue'
import { tripPhotoPreviewUrl } from '../api/trips.ts'
import { n, t } from '../l10n.ts'
import { availableYears, computeTravelStats, filterStatsByYear, sortTopTrips, tripYears } from '../models/tripStats.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { formatDistance } from '../utils/formatTravel.ts'
import { formatTripRange } from '../utils/formatTripDates.ts'

const props = defineProps<{
	stats: TripsStats | null
	trips: TripSummary[]
	mapEntries: TripsMapEntry[]
	loading: boolean
	loadingMap: boolean
	styleUrl: string
}>()

const emit = defineEmits<{
	openTrip: [tripId: string]
}>()

const selectedYear = ref<number | null>(null)
const topSort = ref<TopTripSort>('distance')

const allItems = computed(() => props.stats?.trips ?? [])
const years = computed(() => availableYears(allItems.value))
const yearCounts = computed(() => {
	const counts = new Map<number, number>()
	for (const trip of allItems.value) {
		for (const year of tripYears(trip)) {
			counts.set(year, (counts.get(year) ?? 0) + 1)
		}
	}
	return counts
})

const activeItems = computed(() => filterStatsByYear(allItems.value, selectedYear.value))
const summary = computed(() => computeTravelStats(activeItems.value, selectedYear.value))
const rankedTopTrips = computed(() => sortTopTrips(activeItems.value, topSort.value))
const topSortOptions = computed<Array<{ id: TopTripSort, label: string }>>(() => [
	{ id: 'distance', label: t('tripbook', 'Distance') },
	{ id: 'days', label: t('tripbook', 'Days') },
	{ id: 'photos', label: t('tripbook', 'Photos') },
])
const activeTripIds = computed(() => new Set(activeItems.value.map((trip) => trip.id)))
const filteredMapTrips = computed(() => props.trips.filter((trip) => activeTripIds.value.has(trip.id)))
const filteredMapEntries = computed(() => props.mapEntries.filter((entry) => activeTripIds.value.has(entry.tripId)))
const hasMapPoints = computed(() => filteredMapEntries.value.some((entry) => entry.points.length > 0))

const maxYearTrips = computed(() => Math.max(1, ...summary.value.byYear.map((bucket) => bucket.trips)))
const maxMonthDays = computed(() => Math.max(1, ...summary.value.byMonth.map((bucket) => bucket.days > 0 ? bucket.days : bucket.trips)))
const monthUsesDays = computed(() => summary.value.byMonth.some((bucket) => bucket.days > 0))

const locale = computed(() => (typeof document !== 'undefined' && document.documentElement.lang) || undefined)

function monthShortName(month: number): string {
	return new Intl.DateTimeFormat(locale.value, { month: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(2026, month - 1, 15)))
}

function monthNarrowName(month: number): string {
	return new Intl.DateTimeFormat(locale.value, { month: 'narrow', timeZone: 'UTC' }).format(new Date(Date.UTC(2026, month - 1, 15)))
}

function monthLongName(month: number): string {
	return new Intl.DateTimeFormat(locale.value, { month: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2026, month - 1, 15)))
}

function formatSummaryDistance(distanceM: number, estimated: boolean): string {
	const formatted = formatDistance(distanceM)
	return estimated ? `≈ ${formatted}` : formatted
}

function coverUrl(trip: TripStatItem): string | null {
	const photoId = trip.coverPhotoId ?? trip.firstPhotoId
	return photoId === null ? null : tripPhotoPreviewUrl(photoId, 160, 120)
}

function tripMeta(trip: TripStatItem): string {
	const distance = trip.distanceM !== null && trip.distanceM > 0
		? formatSummaryDistance(trip.distanceM, trip.distanceEstimated)
		: null
	const days = trip.days > 0 ? n('tripbook', '%n day', '%n days', trip.days) : null
	const photos = trip.photos > 0 ? n('tripbook', '%n photo', '%n photos', trip.photos) : null
	const range = formatTripRange({ start: trip.startDate, end: trip.endDate })

	const ordered = topSort.value === 'photos'
		? [photos, days, distance, range]
		: topSort.value === 'days'
			? [days, distance, photos, range]
			: [distance, days, photos, range]

	return ordered.filter((part): part is string => part !== null).join(' · ')
}

function barHeightPercent(value: number, max: number): string {
	if (value <= 0) {
		return '0%'
	}
	return `${Math.max(10, Math.round((value / max) * 100))}%`
}

const tripsBreakdown = computed(() => {
	const parts: string[] = []
	if (summary.value.withPhotosCount > 0) {
		parts.push(t('tripbook', '{count} with photos', { count: summary.value.withPhotosCount }))
	}
	if (summary.value.plannedCount > 0) {
		parts.push(t('tripbook', '{count} planned', { count: summary.value.plannedCount }))
	}
	return parts.join(' · ')
})

const visitedPlacesCount = computed(() => summary.value.linkedPlacesCount)

const visitedPlacesHint = computed(() => {
	const libraryTotal = props.stats?.visitedPlacesTotal ?? 0
	if (selectedYear.value === null && libraryTotal > 0) {
		return t('tripbook', '{count} visited in library', { count: libraryTotal })
	}
	return t('tripbook', 'linked to trips')
})

const hasHighlights = computed(() => summary.value.highlights.longestByDays !== null
	|| summary.value.highlights.furthestByDistance !== null
	|| summary.value.highlights.mostPhotos !== null
	|| summary.value.highlights.busiestMonth !== null)
</script>

<template>
	<div v-if="loading && stats === null" class="trips-stats__loading">
		<NcLoadingIcon :size="32" />
	</div>

	<section v-else class="trips-stats" :aria-label="t('tripbook', 'Travel summary')">
		<div
			v-if="years.length > 0"
			class="trips-stats__years"
			role="group"
			:aria-label="t('tripbook', 'Filter by year')">
			<button
				type="button"
				class="trips-stats__pill"
				:class="{ 'trips-stats__pill--active': selectedYear === null }"
				:aria-pressed="selectedYear === null"
				@click="selectedYear = null">
				<span>{{ t('tripbook', 'All time') }}</span>
				<span class="trips-stats__pill-count">{{ allItems.length }}</span>
			</button>
			<button
				v-for="year in years"
				:key="year"
				type="button"
				class="trips-stats__pill"
				:class="{ 'trips-stats__pill--active': selectedYear === year }"
				:aria-pressed="selectedYear === year"
				@click="selectedYear = year">
				<span>{{ year }}</span>
				<span class="trips-stats__pill-count">{{ yearCounts.get(year) ?? 0 }}</span>
			</button>
		</div>

		<ul class="trips-stats__kpis" :aria-label="t('tripbook', 'Key figures')">
			<li class="trips-stats__kpi">
				<span class="trips-stats__kpi-icon" aria-hidden="true"><TripIcon :size="ICON_SIZE" /></span>
				<span class="trips-stats__kpi-value">{{ summary.tripCount }}</span>
				<span class="trips-stats__kpi-label">{{ t('tripbook', 'Trips') }}</span>
				<span v-if="tripsBreakdown !== ''" class="trips-stats__kpi-sub">{{ tripsBreakdown }}</span>
			</li>
			<li class="trips-stats__kpi">
				<span class="trips-stats__kpi-icon" aria-hidden="true"><CalendarIcon :size="ICON_SIZE" /></span>
				<span class="trips-stats__kpi-value">{{ summary.totalDays }}</span>
				<span class="trips-stats__kpi-label">{{ t('tripbook', 'Days travelled') }}</span>
			</li>
			<li class="trips-stats__kpi">
				<span class="trips-stats__kpi-icon" aria-hidden="true"><RouteIcon :size="ICON_SIZE" /></span>
				<span
					class="trips-stats__kpi-value"
					:title="summary.distanceEstimated
						? t('tripbook', 'Includes straight-line estimates for trips whose route has not been loaded yet')
						: undefined">
					{{ summary.totalDistanceM > 0
						? formatSummaryDistance(summary.totalDistanceM, summary.distanceEstimated)
						: '—' }}
				</span>
				<span class="trips-stats__kpi-label">{{ t('tripbook', 'Distance travelled') }}</span>
			</li>
			<li class="trips-stats__kpi">
				<span class="trips-stats__kpi-icon" aria-hidden="true"><CompassIcon :size="ICON_SIZE" /></span>
				<span class="trips-stats__kpi-value">{{ summary.totalStops }}</span>
				<span class="trips-stats__kpi-label">{{ t('tripbook', 'Stops') }}</span>
			</li>
			<li class="trips-stats__kpi">
				<span class="trips-stats__kpi-icon" aria-hidden="true"><CameraIcon :size="ICON_SIZE" /></span>
				<span class="trips-stats__kpi-value">{{ summary.totalPhotos }}</span>
				<span class="trips-stats__kpi-label">{{ t('tripbook', 'Photos') }}</span>
			</li>
			<li class="trips-stats__kpi">
				<span class="trips-stats__kpi-icon" aria-hidden="true"><VisitedPlaceIcon :size="ICON_SIZE" /></span>
				<span class="trips-stats__kpi-value">{{ visitedPlacesCount }}</span>
				<span class="trips-stats__kpi-label">{{ t('tripbook', 'Places in trips') }}</span>
				<span class="trips-stats__kpi-sub">{{ visitedPlacesHint }}</span>
			</li>
		</ul>

		<div class="trips-stats__columns">
			<div class="trips-stats__charts">
				<div v-if="selectedYear === null && summary.byYear.length >= 2" class="trips-stats__card">
					<h3 class="trips-stats__card-title">
						{{ t('tripbook', 'Trips by year') }}
					</h3>
					<ul class="trips-stats__bars" :aria-label="t('tripbook', 'Trips by year')">
						<li v-for="bucket in summary.byYear" :key="bucket.year" class="trips-stats__bar-col">
							<button
								type="button"
								class="trips-stats__bar-btn"
								:title="t('tripbook', '{year}: {trips}, {days}', {
									year: bucket.year,
									trips: n('tripbook', '%n trip', '%n trips', bucket.trips),
									days: n('tripbook', '%n day', '%n days', bucket.days),
								})"
								@click="selectedYear = bucket.year">
								<span class="trips-stats__bar-value">{{ bucket.trips }}</span>
								<span class="trips-stats__bar-track">
									<span
										class="trips-stats__bar-fill"
										:style="{ height: barHeightPercent(bucket.trips, maxYearTrips) }" />
								</span>
								<span class="trips-stats__bar-label">{{ bucket.year }}</span>
							</button>
						</li>
					</ul>
				</div>

				<div class="trips-stats__card">
					<h3 class="trips-stats__card-title">
						{{ monthUsesDays ? t('tripbook', 'Days travelled by month') : t('tripbook', 'Trips by month') }}
					</h3>
					<ul class="trips-stats__bars trips-stats__bars--months" :aria-label="t('tripbook', 'Activity by month')">
						<li v-for="bucket in summary.byMonth" :key="bucket.month" class="trips-stats__bar-col">
							<div
								class="trips-stats__bar-static"
								:title="`${monthLongName(bucket.month)}: ${n('tripbook', '%n trip', '%n trips', bucket.trips)}, ${n('tripbook', '%n day', '%n days', bucket.days)}`">
								<span class="trips-stats__bar-value">
									{{ (monthUsesDays ? bucket.days : bucket.trips) || '' }}
								</span>
								<span class="trips-stats__bar-track">
									<span
										class="trips-stats__bar-fill"
										:style="{ height: barHeightPercent(monthUsesDays ? bucket.days : bucket.trips, maxMonthDays) }" />
								</span>
								<span class="trips-stats__bar-label trips-stats__bar-label--short">{{ monthShortName(bucket.month) }}</span>
								<span class="trips-stats__bar-label trips-stats__bar-label--narrow" aria-hidden="true">{{ monthNarrowName(bucket.month) }}</span>
							</div>
						</li>
					</ul>
				</div>
			</div>

			<div class="trips-stats__lists">
				<div v-if="hasHighlights" class="trips-stats__card">
					<h3 class="trips-stats__card-title">
						<TrophyIcon :size="ICON_SIZE" class="trips-stats__title-icon" />
						{{ t('tripbook', 'Highlights') }}
					</h3>
					<ul class="trips-stats__highlights">
						<li v-if="summary.highlights.longestByDays !== null">
							<button
								type="button"
								class="trips-stats__highlight-btn"
								@click="emit('openTrip', summary.highlights.longestByDays.id)">
								<span class="trips-stats__highlight-label">{{ t('tripbook', 'Longest trip') }}</span>
								<span class="trips-stats__highlight-name">{{ summary.highlights.longestByDays.name }}</span>
								<span class="trips-stats__highlight-stat">{{ n('tripbook', '%n day', '%n days', summary.highlights.longestByDays.days) }}</span>
							</button>
						</li>
						<li v-if="summary.highlights.furthestByDistance !== null">
							<button
								type="button"
								class="trips-stats__highlight-btn"
								@click="emit('openTrip', summary.highlights.furthestByDistance.id)">
								<span class="trips-stats__highlight-label">{{ t('tripbook', 'Furthest route') }}</span>
								<span class="trips-stats__highlight-name">{{ summary.highlights.furthestByDistance.name }}</span>
								<span class="trips-stats__highlight-stat">
									{{ formatSummaryDistance(
										summary.highlights.furthestByDistance.distanceM!,
										summary.highlights.furthestByDistance.distanceEstimated,
									) }}
								</span>
							</button>
						</li>
						<li v-if="summary.highlights.mostPhotos !== null">
							<button
								type="button"
								class="trips-stats__highlight-btn"
								@click="emit('openTrip', summary.highlights.mostPhotos.id)">
								<span class="trips-stats__highlight-label">{{ t('tripbook', 'Most photographed') }}</span>
								<span class="trips-stats__highlight-name">{{ summary.highlights.mostPhotos.name }}</span>
								<span class="trips-stats__highlight-stat">{{ n('tripbook', '%n photo', '%n photos', summary.highlights.mostPhotos.photos) }}</span>
							</button>
						</li>
						<li v-if="summary.highlights.busiestMonth !== null" class="trips-stats__highlight-static">
							<span class="trips-stats__highlight-label">{{ t('tripbook', 'Busiest month') }}</span>
							<span class="trips-stats__highlight-name">{{ monthLongName(summary.highlights.busiestMonth.month) }}</span>
							<span class="trips-stats__highlight-stat">
								{{ summary.highlights.busiestMonth.days > 0
									? n('tripbook', '%n day', '%n days', summary.highlights.busiestMonth.days)
									: n('tripbook', '%n trip', '%n trips', summary.highlights.busiestMonth.trips) }}
							</span>
						</li>
					</ul>
				</div>

				<div v-if="rankedTopTrips.length > 0" class="trips-stats__card">
					<div class="trips-stats__card-header">
						<h3 class="trips-stats__card-title">
							{{ t('tripbook', 'Top trips') }}
						</h3>
						<div
							class="trips-stats__sort"
							role="group"
							:aria-label="t('tripbook', 'Sort top trips')">
							<button
								v-for="option in topSortOptions"
								:key="option.id"
								type="button"
								class="trips-stats__sort-btn"
								:class="{ 'trips-stats__sort-btn--active': topSort === option.id }"
								:aria-pressed="topSort === option.id"
								@click="topSort = option.id">
								{{ option.label }}
							</button>
						</div>
					</div>
					<ul class="trips-stats__top-list">
						<li v-for="trip in rankedTopTrips" :key="trip.id">
							<button type="button" class="trips-stats__top-item" @click="emit('openTrip', trip.id)">
								<img
									v-if="coverUrl(trip) !== null"
									:src="coverUrl(trip)!"
									alt=""
									class="trips-stats__top-thumb"
									loading="lazy">
								<span v-else class="trips-stats__top-thumb trips-stats__top-thumb--empty" aria-hidden="true">
									<TripIcon :size="ICON_SIZE" />
								</span>
								<span class="trips-stats__top-info">
									<span class="trips-stats__top-name">{{ trip.name }}</span>
									<span v-if="tripMeta(trip) !== ''" class="trips-stats__top-meta">{{ tripMeta(trip) }}</span>
								</span>
							</button>
						</li>
					</ul>
				</div>
			</div>
		</div>

		<div v-if="hasMapPoints || loadingMap" class="trips-stats__map-card">
			<h3 class="trips-stats__card-title">
				{{ selectedYear === null
					? t('tripbook', 'Where you have been')
					: t('tripbook', 'Travels in {year}', { year: selectedYear }) }}
			</h3>
			<div class="trips-stats__map">
				<TripsOverviewMap
					compact
					:trips="filteredMapTrips"
					:entries="filteredMapEntries"
					:loading="loadingMap"
					:styleUrl="styleUrl"
					@openTrip="emit('openTrip', $event)" />
			</div>
		</div>
	</section>
</template>

<style scoped lang="scss">
.trips-stats {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 4);

	&__loading {
		display: flex;
		align-items: center;
		justify-content: center;
		min-height: 240px;
	}

	&__years {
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

	&__kpis {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
		gap: calc(var(--default-grid-baseline) * 3);
		margin: 0;
		padding: 0;
		list-style: none;
	}

	&__kpi {
		display: flex;
		flex-direction: column;
		gap: var(--default-grid-baseline);
		padding: calc(var(--default-grid-baseline) * 4);
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
		background-color: var(--color-main-background);
	}

	&__kpi-icon {
		color: var(--color-primary-element);
	}

	&__kpi-value {
		font-size: 1.75rem;
		font-weight: 700;
		line-height: 1.15;
	}

	&__kpi-label {
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
		font-weight: 600;
	}

	&__kpi-sub {
		color: var(--color-text-maxcontrast);
		font-size: 0.8rem;
		opacity: 0.85;
	}

	&__columns {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(min(340px, 100%), 1fr));
		gap: calc(var(--default-grid-baseline) * 4);
		align-items: start;
	}

	&__charts,
	&__lists {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 4);
	}

	&__card,
	&__map-card {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 3);
		padding: calc(var(--default-grid-baseline) * 4);
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
		background-color: var(--color-main-background);
	}

	&__card-header {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__sort {
		display: inline-flex;
		padding: 2px;
		border: 1px solid var(--color-border-dark);
		border-radius: var(--border-radius-pill);
		background-color: var(--color-background-dark);
	}

	&__sort-btn {
		min-height: 26px;
		padding: 0 calc(var(--default-grid-baseline) * 2);
		border: 0;
		border-radius: var(--border-radius-pill);
		background-color: transparent;
		color: var(--color-main-text);
		font: inherit;
		font-size: 0.75rem;
		cursor: pointer;

		&--active {
			background-color: var(--color-main-background);
			font-weight: 600;
		}
	}

	&__card-title {
		display: flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
		margin: 0;
		font-size: 1rem;
		font-weight: 600;
	}

	&__title-icon {
		color: var(--color-primary-element);
	}

	&__bars {
		display: grid;
		grid-auto-columns: minmax(0, 1fr);
		grid-auto-flow: column;
		gap: calc(var(--default-grid-baseline) * 2);
		margin: 0;
		padding: 0;
		list-style: none;
	}

	&__bar-col {
		min-width: 0;
	}

	&__bar-btn,
	&__bar-static {
		display: flex;
		flex-direction: column;
		align-items: center;
		gap: var(--default-grid-baseline);
		width: 100%;
		padding: var(--default-grid-baseline) 0;
		border: 0;
		border-radius: var(--border-radius);
		background: transparent;
		color: inherit;
		font: inherit;
	}

	&__bar-btn {
		cursor: pointer;

		&:hover {
			background-color: var(--color-background-hover);
		}
	}

	&__bar-value {
		min-height: 1.1em;
		color: var(--color-text-maxcontrast);
		font-size: 0.75rem;
		font-weight: 600;
	}

	&__bar-track {
		display: flex;
		align-items: flex-end;
		justify-content: center;
		width: 100%;
		max-width: 32px;
		height: 112px;
		border-radius: var(--border-radius);
		background-color: var(--color-background-dark);
		overflow: hidden;
	}

	&__bar-fill {
		width: 100%;
		border-radius: var(--border-radius) var(--border-radius) 0 0;
		background-color: var(--color-primary-element);
		transition: height 0.2s ease;
	}

	&__bar-label {
		overflow: hidden;
		max-width: 100%;
		text-overflow: ellipsis;
		white-space: nowrap;
		color: var(--color-text-maxcontrast);
		font-size: 0.75rem;

		&--narrow {
			display: none;
		}
	}

	@media (max-width: 600px) {
		&__bar-label--short {
			display: none;
		}

		&__bar-label--narrow {
			display: inline;
		}
	}

	&__highlights {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
		gap: calc(var(--default-grid-baseline) * 2);
		margin: 0;
		padding: 0;
		list-style: none;

		> li {
			display: flex;
		}
	}

	&__highlight-btn,
	&__highlight-static {
		box-sizing: border-box;
		display: flex;
		flex-direction: column;
		align-items: flex-start;
		gap: 2px;
		width: 100%;
		height: 100%;
		margin: 0;
		padding: calc(var(--default-grid-baseline) * 3);
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-element);
		background-color: var(--color-background-hover);
		color: var(--color-main-text);
		font: inherit;
		text-align: start;
	}

	&__highlight-btn {
		cursor: pointer;

		&:hover {
			border-color: var(--color-primary-element);
		}
	}

	&__highlight-label {
		color: var(--color-text-maxcontrast);
		font-size: 0.75rem;
		text-transform: uppercase;
		letter-spacing: 0.03em;
	}

	&__highlight-name {
		font-weight: 600;
		overflow-wrap: anywhere;
	}

	&__highlight-stat {
		color: var(--color-primary-element);
		font-size: var(--font-size-small);
		font-weight: 600;
	}

	&__top-list {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 2);
		margin: 0;
		padding: 0;
		list-style: none;
	}

	&__top-item {
		display: flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 3);
		width: 100%;
		padding: calc(var(--default-grid-baseline) * 2);
		border: 0;
		border-radius: var(--border-radius-element);
		background: transparent;
		color: var(--color-main-text);
		font: inherit;
		text-align: start;
		cursor: pointer;

		&:hover {
			background-color: var(--color-background-hover);
		}
	}

	&__top-thumb {
		flex-shrink: 0;
		width: 56px;
		height: 42px;
		border-radius: var(--border-radius);
		object-fit: cover;

		&--empty {
			display: flex;
			align-items: center;
			justify-content: center;
			background-color: var(--color-background-dark);
			color: var(--color-text-maxcontrast);
		}
	}

	&__top-info {
		display: flex;
		flex-direction: column;
		min-width: 0;
		gap: 2px;
	}

	&__top-name {
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
		font-weight: 600;
	}

	&__top-meta {
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
		line-height: 1.35;
	}

	&__map {
		border-radius: var(--border-radius-element);
	}
}
</style>
