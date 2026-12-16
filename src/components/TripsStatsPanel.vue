<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { TripsMapEntry, TripsStats, TripStatItem, TripSummary } from '../api/types.ts'
import type { CalendarCell, TopTripSort } from '../models/tripStats.ts'

import { computed, ref, watch } from 'vue'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import TripIcon from 'vue-material-design-icons/BagSuitcaseOutline.vue'
import TripsOverviewMap from './TripsOverviewMap.vue'
import { tripPhotoPreviewUrl } from '../api/trips.ts'
import { n, t } from '../l10n.ts'
import { tripCoverCandidates } from '../models/tripsFilter.ts'
import {
	availableYears,
	buildCalendarRows,
	computeTravelStats,
	filterStatsByYear,
	sortTripsByMetric,
	tripDaysInYearMonth,
	tripYears,
} from '../models/tripStats.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { RouteName } from '../routeNames.ts'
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

const INITIAL_CARDS_LIMIT = 6
const COVER_WIDTH = 480
const COVER_HEIGHT = 320

const selectedYear = ref<number | null>(null)
const selectedTripId = ref<string | null>(null)
const metric = ref<TopTripSort>('distance')
const showAllTrips = ref(false)
const coverCandidateIndex = ref<Record<string, number>>({})
const heroEl = ref<HTMLElement | null>(null)
const panelEl = ref<HTMLElement | null>(null)

const allItems = computed(() => props.stats?.trips ?? [])
watch(allItems, () => {
	coverCandidateIndex.value = {}
})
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
const selectedTrip = computed(() => selectedTripId.value === null
	? null
	: (activeItems.value.find((trip) => trip.id === selectedTripId.value) ?? null))

const panelItems = computed(() => selectedTrip.value !== null ? [selectedTrip.value] : activeItems.value)
const panelYearScope = computed(() => selectedTrip.value !== null ? null : selectedYear.value)
const panelStats = computed(() => computeTravelStats(panelItems.value, panelYearScope.value))
const filteredSummary = computed(() => computeTravelStats(activeItems.value, selectedYear.value))

const highlightedTripIds = computed(() => new Set(panelItems.value.map((trip) => trip.id)))
const hasMapPoints = computed(() => props.mapEntries.some((entry) => entry.points.length > 0))

const calendarRows = computed(() => buildCalendarRows(allItems.value))
const maxCalendarDays = computed(() => {
	let max = 0
	for (const row of calendarRows.value) {
		for (const cell of row.months) {
			if (cell.days > max) {
				max = cell.days
			}
		}
	}
	return Math.max(1, max)
})

const sortedTrips = computed(() => sortTripsByMetric(activeItems.value, metric.value))
const visibleTrips = computed(() => showAllTrips.value ? sortedTrips.value : sortedTrips.value.slice(0, INITIAL_CARDS_LIMIT))
const hasMoreTrips = computed(() => !showAllTrips.value && sortedTrips.value.length > INITIAL_CARDS_LIMIT)

const metricOptions = computed<Array<{ id: TopTripSort, label: string }>>(() => [
	{ id: 'distance', label: t('tripbook', 'Distance') },
	{ id: 'days', label: t('tripbook', 'Days') },
	{ id: 'photos', label: t('tripbook', 'Photos') },
])

const maxMetricValue = computed(() => {
	let max = 0
	for (const trip of activeItems.value) {
		const value = metricValue(trip)
		if (value > max) {
			max = value
		}
	}
	return max
})

const locale = computed(() => (typeof document !== 'undefined' && document.documentElement.lang) || undefined)
const estimatedDistanceTitle = computed(() => t('tripbook', 'Includes straight-line estimates for trips whose route has not been loaded yet'))

function selectYear(year: number | null): void {
	selectedYear.value = year
	selectedTripId.value = null
	showAllTrips.value = false
}

function prefersReducedMotion(): boolean {
	return typeof window !== 'undefined'
		&& typeof window.matchMedia === 'function'
		&& window.matchMedia('(prefers-reduced-motion: reduce)').matches
}

const HERO_SCROLL_GAP_PX = 12

function findStickyHeader(): HTMLElement | null {
	for (const selector of ['.trips-view__header', '.trips-view__title']) {
		const el = document.querySelector<HTMLElement>(selector)
		if (el !== null && getComputedStyle(el).position === 'sticky') {
			return el
		}
	}
	return null
}

function scrollHeroIntoViewIfHidden(): void {
	const hero = heroEl.value
	if (hero === null || typeof window === 'undefined') {
		return
	}
	const target = panelEl.value ?? hero
	const rect = target.getBoundingClientRect()
	const sticky = findStickyHeader()
	const stickyRect = sticky?.getBoundingClientRect()
	const topEdge = stickyRect?.bottom ?? 0
	const visible = rect.top >= topEdge && rect.bottom <= window.innerHeight
	if (!visible && typeof hero.scrollIntoView === 'function') {
		if (stickyRect !== undefined && stickyRect.height > 0) {
			hero.style.scrollMarginTop = `${Math.ceil(stickyRect.height) + HERO_SCROLL_GAP_PX}px`
		}
		hero.scrollIntoView({ behavior: prefersReducedMotion() ? 'auto' : 'smooth', block: 'start' })
	}
}

function toggleTrip(tripId: string): void {
	if (!activeItems.value.some((trip) => trip.id === tripId)) {
		return
	}
	const selecting = selectedTripId.value !== tripId
	selectedTripId.value = selecting ? tripId : null
	if (selecting) {
		scrollHeroIntoViewIfHidden()
	}
}

function monthShortName(month: number): string {
	return new Intl.DateTimeFormat(locale.value, { month: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(2026, month - 1, 15)))
}

function monthNarrowName(month: number): string {
	return new Intl.DateTimeFormat(locale.value, { month: 'narrow', timeZone: 'UTC' }).format(new Date(Date.UTC(2026, month - 1, 15)))
}

function monthLongName(month: number): string {
	return new Intl.DateTimeFormat(locale.value, { month: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2026, month - 1, 15)))
}

function formatList(items: string[]): string {
	if (items.length <= 1) {
		return items[0] ?? ''
	}
	if (typeof Intl !== 'undefined' && 'ListFormat' in Intl) {
		return new Intl.ListFormat(locale.value, { style: 'long', type: 'conjunction' }).format(items)
	}
	return items.join(', ')
}

interface SummaryPart {
	text: string
	title?: string
}

/** Formats the panel summary line as a natural localized list while preserving the `≈` tooltip on distance. */
const panelSummaryParts = computed<SummaryPart[]>(() => {
	const s = panelStats.value
	const elements: Array<{ text: string, title?: string }> = []
	if (selectedTrip.value === null) {
		elements.push({ text: n('tripbook', '%n trip', '%n trips', s.tripCount) })
	}
	if (s.totalDistanceM > 0) {
		const formatted = formatDistance(s.totalDistanceM)
		elements.push({
			text: s.distanceEstimated ? `≈ ${formatted}` : formatted,
			title: s.distanceEstimated ? estimatedDistanceTitle.value : undefined,
		})
	}
	if (s.totalStops > 0) {
		elements.push({ text: n('tripbook', '%n stop', '%n stops', s.totalStops) })
	}
	if (s.totalPhotos > 0) {
		elements.push({ text: n('tripbook', '%n photo', '%n photos', s.totalPhotos) })
	}
	if (s.linkedPlacesCount > 0) {
		elements.push({ text: n('tripbook', '%n linked place', '%n linked places', s.linkedPlacesCount) })
	}
	if (elements.length === 0) {
		return []
	}
	const strings = elements.map((el) => el.text)
	if (typeof Intl !== 'undefined' && 'ListFormat' in Intl) {
		const formatter = new Intl.ListFormat(locale.value, { style: 'long', type: 'conjunction' })
		if (typeof formatter.formatToParts === 'function') {
			let elementIndex = 0
			return formatter.formatToParts(strings).map((part) => {
				if (part.type === 'element') {
					const meta = elements[elementIndex++]
					return { text: part.value, title: meta?.title }
				}
				return { text: part.value }
			})
		}
	}
	const result: SummaryPart[] = []
	elements.forEach((el, index) => {
		if (index > 0) {
			result.push({ text: ', ' })
		}
		result.push(el)
	})
	return result
})

const panelDaysHeading = computed(() => panelStats.value.totalDays === 1
	? t('tripbook', 'travel day')
	: t('tripbook', 'travel days'))

const busiestMonthsText = computed<string | null>(() => {
	const { months, days } = panelStats.value.busiestMonths
	if (months.length === 0 || days <= 0) {
		return null
	}
	const names = formatList(months.map(monthLongName))
	const daysText = n('tripbook', '%n day', '%n days', days)
	return months.length === 1
		? t('tripbook', 'Most travelled month: {months} ({days})', { months: names, days: daysText })
		: t('tripbook', 'Most travelled months: {months} ({days})', { months: names, days: daysText })
})

function isRowDimmed(year: number): boolean {
	if (selectedTrip.value !== null) {
		return !tripYears(selectedTrip.value).includes(year)
	}
	return selectedYear.value !== null && selectedYear.value !== year
}

function cellDays(cell: CalendarCell): number {
	if (selectedTrip.value !== null) {
		const own = tripDaysInYearMonth(selectedTrip.value, cell.year, cell.month)
		return own > 0 ? own : cell.days
	}
	return cell.days
}

function isCellHighlighted(cell: CalendarCell): boolean {
	if (selectedTrip.value !== null) {
		return tripDaysInYearMonth(selectedTrip.value, cell.year, cell.month) > 0
	}
	if (selectedYear.value !== null) {
		return cell.year === selectedYear.value && cell.days > 0
	}
	return cell.days > 0
}

function isCellDimmed(cell: CalendarCell): boolean {
	if (selectedTrip.value !== null) {
		return tripDaysInYearMonth(selectedTrip.value, cell.year, cell.month) === 0
	}
	return selectedYear.value !== null && cell.year !== selectedYear.value
}

function cellTooltip(cell: CalendarCell): string | undefined {
	if (selectedTrip.value !== null) {
		const own = tripDaysInYearMonth(selectedTrip.value, cell.year, cell.month)
		if (own > 0) {
			return `${selectedTrip.value.name} (${n('tripbook', '%n day', '%n days', own)})`
		}
	}
	if (cell.trips.length === 0) {
		return undefined
	}
	return cell.trips.map((entry) => `${entry.name} (${n('tripbook', '%n day', '%n days', entry.days)})`).join(', ')
}

function cellIntensityLevel(cell: CalendarCell): number {
	const value = cellDays(cell)
	if (value <= 0) {
		return 0
	}
	const ratio = value / maxCalendarDays.value
	if (ratio >= 0.75) {
		return 3
	}
	if (ratio >= 0.4) {
		return 2
	}
	return 1
}

function coverUrl(trip: TripStatItem): string | null {
	const candidates = tripCoverCandidates(trip)
	const photoId = candidates[coverCandidateIndex.value[trip.id] ?? 0] ?? null
	return photoId === null ? null : tripPhotoPreviewUrl(photoId, COVER_WIDTH, COVER_HEIGHT)
}

function onCoverError(tripId: string): void {
	coverCandidateIndex.value = {
		...coverCandidateIndex.value,
		[tripId]: (coverCandidateIndex.value[tripId] ?? 0) + 1,
	}
}

function tripDateLabel(trip: TripStatItem): string {
	return formatTripRange({ start: trip.startDate, end: trip.endDate }) ?? t('tripbook', 'No dates yet')
}

function metricValue(trip: TripStatItem): number {
	if (metric.value === 'days') {
		return trip.days
	}
	if (metric.value === 'photos') {
		return trip.photos
	}
	return trip.distanceM ?? 0
}

function metricBarPercent(trip: TripStatItem): string {
	const value = metricValue(trip)
	if (value <= 0 || maxMetricValue.value <= 0) {
		return '0%'
	}
	return `${Math.max(4, Math.round((value / maxMetricValue.value) * 100))}%`
}

function metricLabel(trip: TripStatItem): string {
	if (metric.value === 'days') {
		return trip.days > 0 ? n('tripbook', '%n day', '%n days', trip.days) : '—'
	}
	if (metric.value === 'photos') {
		return trip.photos > 0 ? n('tripbook', '%n photo', '%n photos', trip.photos) : '—'
	}
	if (trip.distanceM === null || trip.distanceM <= 0) {
		return '—'
	}
	const formatted = formatDistance(trip.distanceM)
	return trip.distanceEstimated ? `≈ ${formatted}` : formatted
}

function metricTooltip(trip: TripStatItem): string | undefined {
	if (metric.value === 'distance' && trip.distanceM !== null && trip.distanceM > 0 && trip.distanceEstimated) {
		return estimatedDistanceTitle.value
	}
	return undefined
}

function tripRecordLabels(trip: TripStatItem): string[] {
	if (activeItems.value.length < 2) {
		return []
	}
	const { records } = filteredSummary.value
	const labels: string[] = []
	if (records.longestByDays.has(trip.id)) {
		labels.push(t('tripbook', 'Longest'))
	}
	if (records.furthestByDistance.has(trip.id)) {
		labels.push(t('tripbook', 'Furthest route'))
	}
	if (records.mostPhotos.has(trip.id)) {
		labels.push(t('tripbook', 'Most photographed'))
	}
	return labels
}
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
				@click="selectYear(null)">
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
				@click="selectYear(year)">
				<span>{{ year }}</span>
				<span class="trips-stats__pill-count">{{ yearCounts.get(year) ?? 0 }}</span>
			</button>
		</div>

		<div ref="heroEl" class="trips-stats__hero">
			<TripsOverviewMap
				v-if="hasMapPoints || loadingMap"
				summary
				overlayInset
				:trips="trips"
				:entries="mapEntries"
				:activeTripIds="highlightedTripIds"
				:loading="loadingMap"
				:styleUrl="styleUrl"
				@openTrip="toggleTrip">
				<template #overlay>
					<div ref="panelEl" class="trips-stats__panel" aria-live="polite">
						<p v-if="selectedTrip !== null" class="trips-stats__panel-trip">
							{{ selectedTrip.name }}
						</p>
						<p class="trips-stats__panel-figure">
							<span class="trips-stats__panel-number">{{ panelStats.totalDays }}</span>
							<span class="trips-stats__panel-unit">{{ panelDaysHeading }}</span>
						</p>
						<p v-if="panelSummaryParts.length > 0" class="trips-stats__panel-line">
							<template v-for="(part, index) in panelSummaryParts" :key="index">
								<span v-if="part.title" :title="part.title">{{ part.text }}</span>
								<template v-else>
									{{ part.text }}
								</template>
							</template>
						</p>
						<RouterLink
							v-if="selectedTrip !== null"
							class="trips-stats__panel-action"
							:to="{ name: RouteName.Trip, params: { tripId: selectedTrip.id } }">
							{{ t('tripbook', 'Open trip') }}
						</RouterLink>
					</div>
				</template>
			</TripsOverviewMap>
			<div
				v-else
				ref="panelEl"
				class="trips-stats__panel trips-stats__panel--standalone"
				aria-live="polite">
				<p v-if="selectedTrip !== null" class="trips-stats__panel-trip">
					{{ selectedTrip.name }}
				</p>
				<p class="trips-stats__panel-figure">
					<span class="trips-stats__panel-number">{{ panelStats.totalDays }}</span>
					<span class="trips-stats__panel-unit">{{ panelDaysHeading }}</span>
				</p>
				<p v-if="panelSummaryParts.length > 0" class="trips-stats__panel-line">
					<template v-for="(part, index) in panelSummaryParts" :key="index">
						<span v-if="part.title" :title="part.title">{{ part.text }}</span>
						<template v-else>
							{{ part.text }}
						</template>
					</template>
				</p>
				<RouterLink
					v-if="selectedTrip !== null"
					class="trips-stats__panel-action"
					:to="{ name: RouteName.Trip, params: { tripId: selectedTrip.id } }">
					{{ t('tripbook', 'Open trip') }}
				</RouterLink>
			</div>
		</div>

		<section v-if="calendarRows.length > 0" class="trips-stats__section" aria-labelledby="trips-stats-calendar-title">
			<h3 id="trips-stats-calendar-title" class="trips-stats__section-title">
				{{ t('tripbook', 'When you travelled') }}
			</h3>
			<table class="trips-stats__calendar">
				<thead>
					<tr>
						<th scope="col" class="trips-stats__cal-year-head">
							<span class="trips-stats__sr-only">{{ t('tripbook', 'Year') }}</span>
						</th>
						<th
							v-for="month in 12"
							:key="month"
							scope="col"
							class="trips-stats__cal-month-head">
							<span class="trips-stats__cal-month-short">{{ monthShortName(month) }}</span>
							<span class="trips-stats__cal-month-narrow" aria-hidden="true">{{ monthNarrowName(month) }}</span>
						</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="row in calendarRows"
						:key="row.year"
						:class="{ 'trips-stats__cal-row--dimmed': isRowDimmed(row.year) }">
						<th scope="row" class="trips-stats__cal-year">
							{{ row.year }}
						</th>
						<td
							v-for="cell in row.months"
							:key="cell.month"
							class="trips-stats__cal-cell"
							:class="[
								cellDays(cell) > 0 ? `trips-stats__cal-cell--level-${cellIntensityLevel(cell)}` : 'trips-stats__cal-cell--empty',
								{
									'trips-stats__cal-cell--highlighted': isCellHighlighted(cell),
									'trips-stats__cal-cell--dimmed': isCellDimmed(cell),
								},
							]"
							:title="cellTooltip(cell)">
							<span v-if="cellDays(cell) > 0" class="trips-stats__cal-value">{{ cellDays(cell) }}</span>
						</td>
					</tr>
				</tbody>
			</table>
			<p v-if="busiestMonthsText !== null" class="trips-stats__busiest">
				{{ busiestMonthsText }}
			</p>
		</section>

		<section v-if="sortedTrips.length > 0" class="trips-stats__section" aria-labelledby="trips-stats-trips-title">
			<div class="trips-stats__section-header">
				<h3 id="trips-stats-trips-title" class="trips-stats__section-title">
					{{ t('tripbook', 'Your trips') }}
				</h3>
				<div
					class="trips-stats__sort"
					role="group"
					:aria-label="t('tripbook', 'Sort trips')">
					<button
						v-for="option in metricOptions"
						:key="option.id"
						type="button"
						class="trips-stats__sort-btn"
						:class="{ 'trips-stats__sort-btn--active': metric === option.id }"
						:aria-pressed="metric === option.id"
						@click="metric = option.id">
						{{ option.label }}
					</button>
				</div>
			</div>

			<div class="trips-stats__cards">
				<article
					v-for="trip in visibleTrips"
					:key="trip.id"
					class="trips-stats__card"
					:class="{ 'trips-stats__card--selected': selectedTripId === trip.id }">
					<button
						type="button"
						class="trips-stats__card-select"
						:aria-pressed="selectedTripId === trip.id"
						:aria-label="selectedTripId === trip.id
							? t('tripbook', 'Deselect {name}', { name: trip.name })
							: t('tripbook', 'Select {name}', { name: trip.name })"
						@click="toggleTrip(trip.id)" />
					<div class="trips-stats__card-media">
						<img
							v-if="coverUrl(trip) !== null"
							:src="coverUrl(trip)!"
							:width="COVER_WIDTH"
							:height="COVER_HEIGHT"
							alt=""
							class="trips-stats__card-cover"
							loading="lazy"
							@error="onCoverError(trip.id)">
						<span v-else class="trips-stats__card-placeholder" aria-hidden="true">
							<TripIcon :size="ICON_SIZE * 2" />
						</span>
					</div>
					<div class="trips-stats__card-body">
						<h4 class="trips-stats__card-heading">
							<RouterLink
								class="trips-stats__card-link"
								:to="{ name: RouteName.Trip, params: { tripId: trip.id } }">
								{{ trip.name }}
							</RouterLink>
						</h4>
						<p class="trips-stats__card-dates">
							{{ tripDateLabel(trip) }}
						</p>
						<p v-if="tripRecordLabels(trip).length > 0" class="trips-stats__card-records">
							{{ tripRecordLabels(trip).join(' · ') }}
						</p>
						<div class="trips-stats__card-metric">
							<span class="trips-stats__card-bar-track" aria-hidden="true">
								<span
									class="trips-stats__card-bar-fill"
									:style="{ width: metricBarPercent(trip) }" />
							</span>
							<span class="trips-stats__card-value" :title="metricTooltip(trip)">
								{{ metricLabel(trip) }}
							</span>
						</div>
					</div>
				</article>
			</div>

			<div v-if="hasMoreTrips" class="trips-stats__more">
				<button type="button" class="trips-stats__more-btn" @click="showAllTrips = true">
					{{ t('tripbook', 'Show all') }}
				</button>
			</div>
		</section>
	</section>
</template>

<style scoped lang="scss">
.trips-stats {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 6);

	&__loading {
		display: flex;
		align-items: center;
		justify-content: center;
		min-height: 240px;
	}

	&__sr-only {
		position: absolute;
		width: 1px;
		height: 1px;
		overflow: hidden;
		clip-path: inset(50%);
		white-space: nowrap;
	}

	// Higher specificity than Nextcloud's global `button:not(.button-vue,...) { margin: 3px; }`.
	button.trips-stats__pill,
	button.trips-stats__sort-btn,
	button.trips-stats__card-select,
	button.trips-stats__more-btn {
		margin: 0;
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

		&:focus-visible {
			outline: 2px solid var(--color-primary-element);
			outline-offset: 2px;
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
		opacity: 0.85;
	}

	&__hero {
		position: relative;
		scroll-margin-top: calc(var(--default-clickable-area) + var(--default-grid-baseline) * 10);

		@media (max-width: 768px) {
			scroll-margin-top: calc(var(--default-clickable-area) + var(--default-grid-baseline) * 5);
		}
	}

	&__panel {
		position: absolute;
		bottom: calc(var(--default-grid-baseline) * 3);
		inset-inline-start: calc(var(--default-grid-baseline) * 3);
		z-index: 2;
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 1.5);
		max-width: min(360px, calc(100% - 140px));
		padding: calc(var(--default-grid-baseline) * 3.5) calc(var(--default-grid-baseline) * 4);
		border: 1px solid var(--color-border-dark);
		border-radius: var(--border-radius-large);
		background-color: var(--color-main-background);
		color: var(--color-main-text);
		box-shadow: 0 2px 10px var(--color-box-shadow);

		&--standalone {
			position: static;
			max-width: none;
			box-shadow: none;
		}

		@media (max-width: 640px) {
			position: static;
			max-width: none;
			margin-top: calc(var(--default-grid-baseline) * 2.5);
			box-shadow: none;
		}
	}

	&__panel-trip {
		margin: 0;
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
		font-weight: 600;
	}

	&__panel-figure {
		display: flex;
		align-items: baseline;
		gap: calc(var(--default-grid-baseline) * 2);
		margin: 0;
	}

	&__panel-number {
		font-size: 2.25rem;
		font-weight: 700;
		line-height: 1;
	}

	&__panel-unit {
		color: var(--color-text-maxcontrast);
		font-size: 1rem;
		font-weight: 600;
	}

	&__panel-line {
		margin: 0;
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
		line-height: 1.4;
	}

	&__panel-action {
		align-self: flex-start;
		display: inline-flex;
		align-items: center;
		min-height: 32px;
		margin-top: var(--default-grid-baseline);
		padding: 0 calc(var(--default-grid-baseline) * 3);
		border-radius: var(--border-radius-pill);
		background-color: var(--color-primary-element);
		color: var(--color-primary-element-text);
		font-size: var(--font-size-small);
		font-weight: 600;
		text-decoration: none;

		&:hover {
			background-color: var(--color-primary-element-hover);
		}

		&:focus-visible {
			outline: 2px solid var(--color-main-text);
			outline-offset: 2px;
		}
	}

	&__section {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 3);
	}

	&__section-header {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__section-title {
		margin: 0;
		font-size: 1.125rem;
		font-weight: 600;
	}

	&__calendar {
		width: 100%;
		table-layout: fixed;
		border-collapse: separate;
		border-spacing: 4px;

		@media (max-width: 600px) {
			border-spacing: 2px;
		}
	}

	&__cal-year-head,
	&__cal-year {
		width: 48px;
		padding: 0 calc(var(--default-grid-baseline) * 1.5) 0 0;
		text-align: start;
		font-size: var(--font-size-small);
		font-weight: 600;
		color: var(--color-main-text);

		@media (max-width: 600px) {
			width: 38px;
			padding-inline-end: var(--default-grid-baseline);
			font-size: 0.75rem;
		}
	}

	// Keeps the visually hidden "Year" label anchored inside the table header instead of overflowing .content.
	&__cal-year-head {
		position: relative;
		overflow: hidden;
	}

	&__cal-month-head {
		padding: 0 0 var(--default-grid-baseline);
		text-align: center;
		color: var(--color-text-maxcontrast);
		font-size: 0.75rem;
		font-weight: 600;
	}

	&__cal-month-narrow {
		display: none;
	}

	@media (max-width: 600px) {
		&__cal-month-short {
			display: none;
		}

		&__cal-month-narrow {
			display: inline;
		}
	}

	&__cal-row--dimmed &__cal-year {
		color: var(--color-text-maxcontrast);
		font-weight: 400;
	}

	&__cal-cell {
		height: 34px;
		padding: 0;
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius);
		background-color: var(--color-background-hover);
		color: var(--color-main-text);
		text-align: center;
		vertical-align: middle;
		font-size: var(--font-size-small);
		font-weight: 600;

		@media (max-width: 600px) {
			height: 28px;
			font-size: 0.75rem;
		}

		&--empty {
			background-color: var(--color-main-background);
		}

		&--level-1 {
			border-color: var(--color-primary-element);
			background-color: color-mix(in srgb, var(--color-primary-element) 14%, var(--color-main-background));
		}

		&--level-2 {
			border-color: var(--color-primary-element);
			background-color: color-mix(in srgb, var(--color-primary-element) 26%, var(--color-main-background));
		}

		&--level-3 {
			border-color: var(--color-primary-element);
			background-color: var(--color-primary-element);
			color: var(--color-primary-element-text);
		}

		&--highlighted {
			box-shadow: inset 0 0 0 1px var(--color-primary-element);
		}

		&--dimmed {
			border-color: var(--color-border);
			background-color: var(--color-background-hover);
			color: var(--color-text-maxcontrast);
			font-weight: 400;
			box-shadow: none;
		}

		&--empty#{&}--dimmed {
			background-color: var(--color-main-background);
		}
	}

	&__busiest {
		margin: 0;
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
	}

	&__sort {
		display: inline-flex;
		padding: 2px;
		border: 1px solid var(--color-border-dark);
		border-radius: var(--border-radius-pill);
		background-color: var(--color-background-dark);
	}

	&__sort-btn {
		min-height: 28px;
		padding: 0 calc(var(--default-grid-baseline) * 2.5);
		border: 0;
		border-radius: var(--border-radius-pill);
		background-color: transparent;
		color: var(--color-main-text);
		font: inherit;
		font-size: var(--font-size-small);
		cursor: pointer;

		&:focus-visible {
			outline: 2px solid var(--color-primary-element);
			outline-offset: 2px;
		}

		&--active {
			background-color: var(--color-main-background);
			font-weight: 600;
		}
	}

	&__cards {
		display: grid;
		grid-template-columns: repeat(3, minmax(0, 1fr));
		gap: calc(var(--default-grid-baseline) * 4);

		@media (max-width: 960px) {
			grid-template-columns: repeat(2, minmax(0, 1fr));
		}

		@media (max-width: 600px) {
			grid-template-columns: 1fr;
		}
	}

	&__card {
		position: relative;
		display: flex;
		flex-direction: column;
		overflow: hidden;
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
		background-color: var(--color-main-background);
		color: var(--color-main-text);
		transition: border-color 0.15s ease, box-shadow 0.15s ease;

		&:hover {
			border-color: var(--color-border-maxcontrast);
		}

		&:has(.trips-stats__card-select:focus-visible) {
			outline: 2px solid var(--color-primary-element);
			outline-offset: 2px;
		}

		&--selected {
			border-color: var(--color-primary-element);
			box-shadow: 0 0 0 2px var(--color-primary-element);
		}

		@media (prefers-reduced-motion: reduce) {
			transition: none;
		}
	}

	// Stretched sibling button makes the card selectable without nesting the heading link inside a button.
	// High specificity beats Nextcloud's global button hover/focus background rules.
	button.trips-stats__card-select {
		position: absolute;
		inset: 0;
		z-index: 0;
		width: 100%;
		height: 100%;
		padding: 0;
		border: 0;
		background-color: transparent;
		box-shadow: none;
		cursor: pointer;

		&:hover,
		&:focus,
		&:focus-visible,
		&:active {
			background-color: transparent;
			box-shadow: none;
			outline: none;
		}
	}

	&__card-media {
		position: relative;
		z-index: 1;
		aspect-ratio: 3 / 2;
		width: 100%;
		overflow: hidden;
		background-color: var(--color-background-dark);
		pointer-events: none;
	}

	&__card-cover {
		position: absolute;
		inset: 0;
		display: block;
		width: 100%;
		height: 100%;
		object-fit: cover;
	}

	&__card-placeholder {
		position: absolute;
		inset: 0;
		display: flex;
		align-items: center;
		justify-content: center;
		width: 100%;
		height: 100%;
		color: var(--color-text-maxcontrast);
	}

	&__card-body {
		position: relative;
		z-index: 1;
		display: flex;
		flex: 1;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 1.5);
		padding: calc(var(--default-grid-baseline) * 3.5);
		pointer-events: none;
	}

	&__card-heading {
		margin: 0;
		font-size: 1rem;
		font-weight: 600;
		line-height: 1.3;
	}

	&__card-link {
		position: relative;
		z-index: 1;
		color: var(--color-main-text);
		text-decoration: none;
		pointer-events: auto;

		&:hover {
			text-decoration: underline;
		}

		&:focus-visible {
			outline: 2px solid var(--color-primary-element);
			outline-offset: 2px;
			border-radius: 2px;
		}
	}

	&__card-dates {
		margin: 0;
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
	}

	&__card-records {
		margin: 0;
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
		font-weight: 600;
	}

	&__card-metric {
		display: flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2.5);
		margin-top: auto;
		padding-top: var(--default-grid-baseline);
	}

	&__card-bar-track {
		flex: 1;
		height: 6px;
		border-radius: var(--border-radius-pill);
		background-color: var(--color-background-dark);
		overflow: hidden;
	}

	&__card-bar-fill {
		display: block;
		height: 100%;
		border-radius: var(--border-radius-pill);
		background-color: var(--color-primary-element);
		transition: width 0.2s ease;

		@media (prefers-reduced-motion: reduce) {
			transition: none;
		}
	}

	&__card-value {
		flex-shrink: 0;
		color: var(--color-main-text);
		font-size: var(--font-size-small);
		font-weight: 600;
		pointer-events: auto;
	}

	&__more {
		display: flex;
		justify-content: center;
	}

	&__more-btn {
		min-height: 36px;
		padding: 0 calc(var(--default-grid-baseline) * 4);
		border: 1px solid var(--color-border-dark);
		border-radius: var(--border-radius-pill);
		background-color: var(--color-main-background);
		color: var(--color-main-text);
		font: inherit;
		font-size: var(--font-size-small);
		font-weight: 600;
		cursor: pointer;

		&:hover {
			background-color: var(--color-background-hover);
		}

		&:focus-visible {
			outline: 2px solid var(--color-primary-element);
			outline-offset: 2px;
		}
	}
}
</style>
