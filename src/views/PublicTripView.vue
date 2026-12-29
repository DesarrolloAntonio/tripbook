<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { PublicTrip, TripRoute } from '../api/types.ts'
import type { StopDay, TripStop } from '../models/tripStops.ts'

import { computed, onMounted, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcRichText from '@nextcloud/vue/components/NcRichText'
import TripIcon from 'vue-material-design-icons/BagSuitcaseOutline.vue'
import OpenIcon from 'vue-material-design-icons/ChevronDown.vue'
import FoldedIcon from 'vue-material-design-icons/ChevronRight.vue'
import ExportIcon from 'vue-material-design-icons/DownloadOutline.vue'
import PrintIcon from 'vue-material-design-icons/PrinterOutline.vue'
import PhotoLightbox from '../components/PhotoLightbox.vue'
import TripDayBar from '../components/TripDayBar.vue'
import TripFigures from '../components/TripFigures.vue'
import TripLeg from '../components/TripLeg.vue'
import TripMap from '../components/TripMap.vue'
import TripPhotoGrid from '../components/TripPhotoGrid.vue'
import { getPublicTripRoute, publicTripGpxUrl, publicTripPhotoPreviewUrl } from '../api/trips.ts'
import { usePrintMode } from '../composables/usePrintMode.ts'
import { useTripViewState } from '../composables/useTripViewState.ts'
import { n, t } from '../l10n.ts'
import { adaptPublicTrip } from '../models/publicTrip.ts'
import { tripRange } from '../models/trip.ts'
import { dayDistanceSummary, daysWithStops, hasRoutablePoints, isRouteEstimated, previousStopOfDay, routeLegBetween, stopsOf, straightRoute } from '../models/tripStops.ts'
import { ICON_SIZE } from '../models/ui.ts'
import { formatTimeRange, formatTripRange } from '../utils/formatTripDates.ts'
import { ALL_DAYS, dayAnchor, dayHeading, dayKey, stopAnchor, stopTitle } from '../utils/stopLabels.ts'

const props = defineProps<{
	trip: PublicTrip | null
	mapStyleUrl: string
}>()

const COVER_WIDTH = 1600
const COVER_HEIGHT = 600

const folded = ref<Set<string>>(new Set())
const coverMissing = ref(false)
const loadedFullRoute = ref<TripRoute | null>(null)
const dayRoutes = ref<Record<string, TripRoute>>({})
const tripMap = ref<InstanceType<typeof TripMap> | null>(null)
const { printing, printTrip } = usePrintMode(() => tripMap.value?.prepareForPrint?.())

const adapted = computed(() => props.trip === null ? null : adaptPublicTrip(props.trip))
const stops = computed(() => adapted.value === null ? [] : stopsOf(adapted.value.stops, adapted.value.photos))
const days = computed(() => adapted.value === null ? [] : daysWithStops(stops.value, adapted.value.photos, adapted.value.trip))
const range = computed(() => adapted.value === null ? null : formatTripRange(tripRange(adapted.value.trip, adapted.value.photos, adapted.value.stops)))
const allPhotos = computed(() => adapted.value?.photos ?? [])
const effectiveFullRoute = computed<TripRoute | null>(() => props.trip?.route ?? loadedFullRoute.value)
const fullRoute = computed<TripRoute>(() => effectiveFullRoute.value ?? straightRoute(stops.value))

const {
	activeDay,
	firstDate,
	shownDays,
	shownStops,
	shownMapPhotos,
	shownRoute,
	selectDay,
	lightboxPhotos,
	lightboxIndex,
	openPhoto,
	openCluster,
} = useTripViewState({
	days,
	allPhotos,
	fullRoute,
	dayRouteFor: (day) => dayRoutes.value[day],
	canOpenPhotos: () => Boolean(props.trip?.showPhotos),
	onUnfoldDay: (key) => {
		if (folded.value.has(key)) {
			const next = new Set(folded.value)
			next.delete(key)
			folded.value = next
		}
	},
})

const dayDistance = computed(() => activeDay.value === ALL_DAYS
	? null
	: dayDistanceSummary(stops.value, shownDays.value[0], effectiveFullRoute.value, dayRoutes.value[activeDay.value]))

const shownFigures = computed(() => {
	if (props.trip === null || props.trip.figures === null) {
		return null
	}
	if (activeDay.value === ALL_DAYS) {
		const distanceM = props.trip.figures.distanceM ?? effectiveFullRoute.value?.distanceM ?? null
		return distanceM === props.trip.figures.distanceM
			? props.trip.figures
			: { ...props.trip.figures, distanceM }
	}
	return {
		days: 0,
		stops: shownStops.value.length,
		photos: props.trip.showPhotos ? shownMapPhotos.value.length : 0,
		distanceM: dayDistance.value?.distanceM ?? null,
	}
})

const distanceEstimated = computed(() => activeDay.value === ALL_DAYS
	? isRouteEstimated(effectiveFullRoute.value)
	: (dayDistance.value?.estimated ?? false))

onMounted(async () => {
	if (props.trip !== null) {
		document.title = props.trip.name
		if (props.trip.showMap && props.trip.route === null && hasRoutablePoints(stops.value)) {
			try {
				loadedFullRoute.value = await getPublicTripRoute(props.trip.token)
			} catch {
				// Falls back to straight line between stops.
			}
		}
	}
})

watch([activeDay, shownStops], async ([day, dayStops]) => {
	if (props.trip === null || !props.trip.showMap || day === ALL_DAYS || dayRoutes.value[day] !== undefined) {
		return
	}
	if (!hasRoutablePoints(dayStops)) {
		return
	}
	try {
		const loaded = await getPublicTripRoute(props.trip.token, day)
		dayRoutes.value = { ...dayRoutes.value, [day]: loaded }
	} catch {
		// Falls back to straight line between the day's stops.
	}
})

function transferOrigin(day: StopDay): TripStop | null {
	return previousStopOfDay(stops.value, day)
}

function previewUrl(photoId: string, width: number, height: number): string {
	return props.trip === null ? '' : publicTripPhotoPreviewUrl(props.trip.token, photoId, width, height)
}

function stopHeading(stop: TripStop): string {
	return stop.stop.name ?? adapted.value?.placeNames.get(stop.stop.id) ?? stopTitle(stop)
}

function stopDetails(stop: TripStop): string | null {
	if (stop.photos.length === 0) {
		return null
	}
	const count = n('tripbook', '%n photo', '%n photos', stop.photos.length)
	const dated = stop.photos.map((photo) => photo.takenAt).filter((takenAt) => takenAt !== null)
	return dated.length === 0 ? count : `${formatTimeRange(dated.at(0)!, dated.at(-1)!)} · ${count}`
}

function isFolded(day: StopDay): boolean {
	return !printing.value && folded.value.has(dayKey(day.date))
}

function toggleDay(day: StopDay): void {
	const next = new Set(folded.value)
	const key = dayKey(day.date)
	if (next.has(key)) {
		next.delete(key)
	} else {
		next.add(key)
	}
	folded.value = next
}

function foldedSummary(day: StopDay): string {
	const photos = day.loose.length + day.stops.reduce((total, stop) => total + stop.photos.length, 0)
	return photos > 0
		? n('tripbook', '%n photo', '%n photos', photos)
		: n('tripbook', '%n stop', '%n stops', day.stops.length)
}

function scrollToStop(stopId: string): void {
	document.getElementById(stopAnchor(stopId))?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

function focusStopOnMap(stopId: string): void {
	tripMap.value?.focusStop?.(stopId)
}

function focusPointOnMap(lat: number, lon: number): void {
	tripMap.value?.focusPoint?.(lat, lon)
}
</script>

<template>
	<main class="public-trip">
		<NcEmptyContent
			v-if="props.trip === null"
			:name="t('tripbook', 'Shared trip not found')"
			:description="t('tripbook', 'This link may have expired or been revoked by its owner.')">
			<template #icon>
				<TripIcon />
			</template>
		</NcEmptyContent>
		<article v-else class="public-trip__body">
			<header class="public-trip__header">
				<img
					v-if="props.trip.showPhotos && props.trip.coverPhotoId && !coverMissing"
					class="public-trip__cover"
					:src="previewUrl(props.trip.coverPhotoId, COVER_WIDTH, COVER_HEIGHT)"
					alt=""
					@error="coverMissing = true">
				<div class="public-trip__heading-row">
					<div>
						<h1>{{ props.trip.name }}</h1>
						<p v-if="range" class="public-trip__range">
							{{ range }}
						</p>
					</div>
					<div class="public-trip__actions">
						<NcButton
							v-if="props.trip.showMap && stops.some((stop) => stop.position !== null)"
							:href="publicTripGpxUrl(props.trip.token)"
							download
							variant="secondary">
							<template #icon>
								<ExportIcon :size="ICON_SIZE" />
							</template>
							{{ t('tripbook', 'Export GPX') }}
						</NcButton>
						<NcButton variant="tertiary" @click="printTrip">
							<template #icon>
								<PrintIcon :size="ICON_SIZE" />
							</template>
							{{ t('tripbook', 'Print') }}
						</NcButton>
					</div>
				</div>
			</header>

			<TripFigures
				v-if="props.trip.showFigures && shownFigures !== null"
				:figures="shownFigures"
				:estimatedDistance="distanceEstimated" />

			<div v-if="props.trip.showNotes && props.trip.notes" class="public-trip__note">
				<NcRichText :text="props.trip.notes" :useMarkdown="true" />
			</div>

			<TripDayBar
				v-if="props.trip.showDays && days.length > 1"
				:days="days"
				:selected="activeDay"
				@select="selectDay" />

			<TripMap
				v-if="props.trip.showMap"
				ref="tripMap"
				:photos="props.trip.showPhotos ? shownMapPhotos : []"
				:stops="shownStops"
				:route="shownRoute"
				:focusKey="activeDay"
				:styleUrl="props.mapStyleUrl"
				:previewUrl="previewUrl"
				:printing="printing"
				hideUnlocatedNotice
				@open="openPhoto"
				@openCluster="openCluster"
				@openStop="scrollToStop" />

			<div v-if="props.trip.showDays && shownDays.length > 0" class="public-trip__days">
				<section
					v-for="day in shownDays"
					:id="dayAnchor(day.date)"
					:key="dayKey(day.date)"
					class="public-trip__day">
					<header class="public-trip__day-header">
						<h2>
							<button
								type="button"
								class="public-trip__day-toggle"
								:aria-expanded="!isFolded(day)"
								@click="toggleDay(day)">
								<FoldedIcon
									v-if="isFolded(day)"
									:size="ICON_SIZE"
									title=""
									aria-hidden="true" />
								<OpenIcon
									v-else
									:size="ICON_SIZE"
									title=""
									aria-hidden="true" />
								{{ dayHeading(firstDate, day) }}
							</button>
						</h2>
						<span v-if="isFolded(day)" class="public-trip__summary">
							{{ foldedSummary(day) }}
						</span>
					</header>
					<template v-if="!isFolded(day)">
						<div v-if="props.trip.showNotes && day.date && props.trip.dayNotes?.[day.date]" class="public-trip__note">
							<NcRichText :text="props.trip.dayNotes[day.date]!" :useMarkdown="true" />
						</div>
						<div v-if="day.stops.length > 0" class="public-trip__timeline">
							<TripLeg
								v-if="transferOrigin(day) !== null"
								:from="transferOrigin(day)!"
								:to="day.stops[0]!"
								:routeLeg="routeLegBetween(effectiveFullRoute, transferOrigin(day)!.stop.id, day.stops[0]!.stop.id)"
								transfer />
							<template v-for="(stop, index) in day.stops" :key="stop.stop.id">
								<TripLeg
									v-if="index > 0"
									:from="day.stops[index - 1]!"
									:to="stop"
									:routeLeg="routeLegBetween(shownRoute, day.stops[index - 1]!.stop.id, stop.stop.id)" />
								<section :id="stopAnchor(stop.stop.id)" class="public-trip__stop">
									<header class="public-trip__stop-header">
										<button
											v-if="props.trip.showMap && stop.position"
											type="button"
											class="public-trip__stop-number public-trip__stop-number--focusable"
											:title="t('tripbook', 'Show on map')"
											:aria-label="t('tripbook', 'Show stop {number} on map', { number: stop.number })"
											@click="focusStopOnMap(stop.stop.id)">
											{{ stop.number }}
										</button>
										<span v-else class="public-trip__stop-number" aria-hidden="true">{{ stop.number }}</span>
										<div class="public-trip__stop-text">
											<h3>{{ stopHeading(stop) }}</h3>
											<p v-if="stopDetails(stop)" class="public-trip__stop-details">
												{{ stopDetails(stop) }}
											</p>
										</div>
									</header>
									<TripPhotoGrid
										v-if="props.trip.showPhotos && stop.photos.length > 0"
										class="public-trip__stop-photos"
										:photos="stop.photos"
										:previewUrl="previewUrl"
										@open="openPhoto" />
									<div v-if="props.trip.showNotes && stop.stop.note" class="public-trip__stop-note">
										<NcRichText :text="stop.stop.note" :useMarkdown="true" />
									</div>
								</section>
							</template>
						</div>
						<div v-if="props.trip.showPhotos && day.loose.length > 0">
							<h3 v-if="day.stops.length > 0" class="public-trip__loose">
								{{ t('tripbook', 'Other photos') }}
							</h3>
							<TripPhotoGrid
								:photos="day.loose"
								:previewUrl="previewUrl"
								@open="openPhoto" />
						</div>
					</template>
				</section>
			</div>

			<PhotoLightbox
				v-if="props.trip.showPhotos"
				v-model:index="lightboxIndex"
				:photos="lightboxPhotos"
				:stops="stops"
				:route="props.trip.showMap ? shownRoute : null"
				:mapStyleUrl="props.trip.showMap ? props.mapStyleUrl : undefined"
				:previewUrl="previewUrl"
				hideFileLink
				@focusOnMap="focusPointOnMap" />

			<div class="public-trip__footer" role="note">
				{{ t('tripbook', 'Shared with Tripbook') }}
			</div>
		</article>
	</main>
</template>

<style scoped lang="scss">
@use '../styles/timeline.scss';

// Nextcloud fixes `body` to the viewport height; let the public trip page scroll naturally.
:global(body#body-public:has(#tripbook-public)) {
	position: static;
	height: auto;
	min-height: 100%;
	overflow-y: auto;
	background-attachment: fixed;
}

:global(#body-public #content.app-tripbook) {
	position: static;
	display: block;
	width: 100%;
	max-width: 1120px;
	height: auto;
	min-height: auto;
	margin: calc(var(--header-height, 50px) + var(--default-grid-baseline) * 4) auto 0;
	padding: 0 calc(var(--default-grid-baseline) * 4) calc(var(--footer-height, 72px) + var(--default-grid-baseline) * 8);
	overflow: visible;
	text-align: start;
	box-sizing: border-box;
}

:global(#tripbook-public) {
	width: 100%;
}

.public-trip {
	width: 100%;
	padding: calc(var(--default-grid-baseline) * 6);
	border-radius: var(--border-radius-container-large, var(--border-radius-container));
	background: var(--color-main-background);
	color: var(--color-main-text);
	box-shadow: 0 8px 32px var(--color-box-shadow);
	box-sizing: border-box;

	@media (max-width: 640px) {
		padding: calc(var(--default-grid-baseline) * 4);
	}

	&__body {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 6);
	}

	&__header {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 2);

		h1 {
			margin: 0;
			font-size: 1.75rem;
			font-weight: bold;
		}
	}

	&__heading-row {
		display: flex;
		flex-wrap: wrap;
		align-items: flex-start;
		justify-content: space-between;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__actions {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: var(--default-grid-baseline);
		flex-shrink: 0;
	}

	&__cover {
		width: 100%;
		height: clamp(180px, 32vh, 360px);
		object-fit: cover;
		border-radius: var(--border-radius-container);
	}

	&__range,
	&__summary,
	&__stop-details {
		margin: 0;
		color: var(--color-text-maxcontrast);
	}

	&__days {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 8);
	}

	&__day {
		display: flex;
		flex-direction: column;
		gap: calc(var(--default-grid-baseline) * 5);
		scroll-margin-top: calc(var(--default-grid-baseline) * 14);
	}

	&__day-header {
		display: flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);

		h2 {
			margin: 0;
			font-size: var(--default-font-size);
			font-weight: bold;
		}
	}

	&__day-toggle {
		display: inline-flex;
		align-items: center;
		gap: var(--default-grid-baseline);
		padding: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 2) var(--default-grid-baseline) 0;
		margin: 0;
		border: none;
		border-radius: var(--border-radius);
		background: transparent;
		color: inherit;
		font: inherit;
		cursor: pointer;

		&:hover {
			background: var(--color-background-hover);
		}
	}

	&__stop {
		@include timeline.rail($from: calc(var(--default-clickable-area) / 2));
		scroll-margin-top: calc(var(--default-grid-baseline) * 4);
	}

	&__stop-header {
		display: flex;
		align-items: flex-start;
		gap: timeline.$gap;
		margin-bottom: calc(var(--default-grid-baseline) * 2);
	}

	&__stop-number {
		--size: #{timeline.$marker};
		position: relative;
		flex-shrink: 0;
		min-width: var(--size);
		padding: 0;
		margin-top: calc((var(--default-clickable-area) - var(--size)) / 2);
		border: none;
		border-radius: var(--border-radius-pill);
		background: var(--color-primary-element);
		color: var(--color-primary-element-text);
		font: inherit;
		font-weight: bold;
		line-height: var(--size);
		text-align: center;

		&--focusable {
			cursor: pointer;
			transition: transform 0.15s ease, box-shadow 0.15s ease;

			&:hover {
				transform: scale(1.1);
				box-shadow: 0 2px 6px var(--color-box-shadow);
			}

			&:focus-visible {
				outline: 2px solid var(--color-main-text);
				outline-offset: 2px;
			}
		}
	}

	&__stop-text {
		flex: 1;
		min-width: 0;

		h3 {
			margin: 0;
			font-size: var(--default-font-size);
			font-weight: bold;
			line-height: var(--default-clickable-area);
		}
	}

	&__stop-photos,
	&__stop-note {
		padding-inline-start: calc(timeline.$marker + timeline.$gap);
	}

	&__stop-note {
		margin-top: calc(var(--default-grid-baseline) * 2);
	}

	&__loose {
		margin: 0 0 calc(var(--default-grid-baseline) * 2);
		color: var(--color-text-maxcontrast);
		font-size: var(--default-font-size);
		font-weight: normal;
	}

	&__footer {
		padding-top: calc(var(--default-grid-baseline) * 4);
		border-top: 1px solid var(--color-border);
		color: var(--color-text-maxcontrast);
		text-align: center;
	}
}
</style>
