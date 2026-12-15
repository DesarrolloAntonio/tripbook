<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { GeoJSONSource, MapLayerMouseEvent, Popup } from 'maplibre-gl'
import type { TripsMapEntry, TripSummary } from '../api/types.ts'

import { computed, ref, watch } from 'vue'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import MapIcon from 'vue-material-design-icons/MapOutline.vue'
import { tripPhotoPreviewUrl } from '../api/trips.ts'
import { useMapLibreMap } from '../composables/useMapLibreMap.ts'
import { n, t } from '../l10n.ts'
import { logger } from '../logger.ts'
import { tripCoverCandidates, tripSummaryRange } from '../models/tripsFilter.ts'
import { reportError } from '../reportError.ts'
import { formatTripRange } from '../utils/formatTripDates.ts'
import { buildPopupContent } from '../utils/mapPopup.ts'
import { buildOverviewGeoJson } from '../utils/tripsOverviewMap.ts'

const props = defineProps<{
	trips: TripSummary[]
	entries: TripsMapEntry[]
	loading: boolean
	styleUrl: string
	/** Uses a shorter height suited for embedded panels like Travel Summary. */
	compact?: boolean
}>()

const emit = defineEmits<{
	openTrip: [tripId: string]
}>()

const LINES_SOURCE = 'trips-overview-lines'
const POINTS_SOURCE = 'trips-overview-points'
const SOLID_LINE_LAYER = 'trips-overview-lines-solid'
const DASHED_LINE_LAYER = 'trips-overview-lines-dashed'
const POINTS_LAYER = 'trips-overview-points-layer'
const FIT_PADDING = 64
const FIT_MAX_ZOOM = 11

const container = ref<HTMLElement | null>(null)
const data = computed(() => buildOverviewGeoJson(props.trips, props.entries))
const tripsById = computed(() => new Map(props.trips.map((trip) => [trip.id, trip])))

let popup: Popup | undefined

const { map, setCursor } = useMapLibreMap({
	container,
	createOptions: () => ({
		style: props.styleUrl,
		bounds: data.value.bounds ?? undefined,
		fitBoundsOptions: { padding: FIT_PADDING, maxZoom: FIT_MAX_ZOOM },
		attributionControl: { compact: true },
		cooperativeGestures: true,
	}),
	navigation: 'bottom-right',
	onMapError: (error) => logger.warn('Trips overview map error', { error }),
	onError: (error) => reportError(t('tripbook', 'Could not load the map'), error),
	onCleanup: () => {
		popup?.remove()
		popup = undefined
	},
	onCreated: (maplibre) => {
		popup = new maplibre.Popup({ className: 'map-popup', closeButton: false, closeOnClick: false, offset: 12 })
	},
	onLoad: (_maplibre, instance) => {
		const hoverPopup = popup
		instance.addSource(LINES_SOURCE, { type: 'geojson', data: data.value.lines })
		instance.addSource(POINTS_SOURCE, { type: 'geojson', data: data.value.points })

		instance.addLayer({
			id: SOLID_LINE_LAYER,
			type: 'line',
			source: LINES_SOURCE,
			filter: ['==', ['get', 'planned'], false],
			paint: {
				'line-color': ['get', 'color'],
				'line-width': 3,
				'line-opacity': 0.85,
			},
			layout: { 'line-cap': 'round', 'line-join': 'round' },
		})

		instance.addLayer({
			id: DASHED_LINE_LAYER,
			type: 'line',
			source: LINES_SOURCE,
			filter: ['==', ['get', 'planned'], true],
			paint: {
				'line-color': ['get', 'color'],
				'line-width': 3,
				'line-dasharray': [2, 2],
				'line-opacity': 0.85,
			},
			layout: { 'line-cap': 'round', 'line-join': 'round' },
		})

		instance.addLayer({
			id: POINTS_LAYER,
			type: 'circle',
			source: POINTS_SOURCE,
			paint: {
				'circle-color': ['get', 'color'],
				'circle-radius': 6,
				'circle-stroke-color': '#ffffff',
				'circle-stroke-width': 2,
			},
		})

		const interactiveLayers = [POINTS_LAYER, SOLID_LINE_LAYER, DASHED_LINE_LAYER]
		for (const layerId of interactiveLayers) {
			instance.on('mouseenter', layerId, () => {
				setCursor('pointer')
			})
			instance.on('mouseleave', layerId, () => {
				setCursor('')
				hoverPopup?.remove()
			})
			instance.on('click', layerId, (event: MapLayerMouseEvent) => {
				const tripId = event.features?.[0]?.properties?.tripId
				if (typeof tripId === 'string') {
					emit('openTrip', tripId)
				}
			})
		}

		instance.on('mousemove', POINTS_LAYER, (event: MapLayerMouseEvent) => {
			const feature = event.features?.[0]
			const tripId = feature?.properties?.tripId
			if (typeof tripId !== 'string' || hoverPopup === undefined) {
				return
			}
			const trip = tripsById.value.get(tripId)
			if (trip === undefined) {
				return
			}
			const stopName = typeof feature?.properties?.stopName === 'string' && feature.properties.stopName !== ''
				? feature.properties.stopName
				: null
			const range = formatTripRange(tripSummaryRange(trip))
			const detail = [stopName, range].filter((part) => part !== null && part !== '').join(' · ') || null
			const coverId = tripCoverCandidates(trip)[0] ?? null
			const coverUrl = coverId === null ? null : tripPhotoPreviewUrl(coverId, 256, 192)
			hoverPopup
				.setLngLat(event.lngLat)
				.setDOMContent(buildPopupContent({ name: trip.name, detail, coverUrl }))
				.addTo(instance)
		})
	},
})

watch(data, (next) => {
	if (map.value === undefined) {
		return
	}
	map.value.getSource<GeoJSONSource>(LINES_SOURCE)?.setData(next.lines)
	map.value.getSource<GeoJSONSource>(POINTS_SOURCE)?.setData(next.points)
	if (next.bounds !== null) {
		map.value.fitBounds(next.bounds, { padding: FIT_PADDING, maxZoom: FIT_MAX_ZOOM })
	}
})
</script>

<template>
	<div class="trips-overview-map" :class="{ 'trips-overview-map--compact': compact }">
		<div v-if="loading" class="trips-overview-map__loading">
			<NcLoadingIcon :size="32" />
		</div>
		<NcEmptyContent
			v-else-if="data.bounds === null"
			:name="t('tripbook', 'No mapped stops yet')"
			:description="t('tripbook', 'Add locations to your stops or import geotagged photos to see your trips on the map')">
			<template #icon>
				<MapIcon :size="48" />
			</template>
		</NcEmptyContent>
		<template v-else>
			<div
				ref="container"
				class="trips-overview-map__canvas"
				role="region"
				:aria-label="t('tripbook', 'Map of your trips')" />
			<div class="trips-overview-map__legend">
				<span class="trips-overview-map__legend-item">
					<span class="trips-overview-map__swatch trips-overview-map__swatch--solid" aria-hidden="true" />
					{{ t('tripbook', 'With photos') }}
				</span>
				<span class="trips-overview-map__legend-item">
					<span class="trips-overview-map__swatch trips-overview-map__swatch--dashed" aria-hidden="true" />
					{{ t('tripbook', 'Planned') }}
				</span>
				<span class="trips-overview-map__count">
					{{ n('tripbook', '%n trip on map', '%n trips on map', data.tripCount) }}
				</span>
			</div>
		</template>
	</div>
</template>

<style scoped lang="scss">
.trips-overview-map {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);

	&__loading {
		display: grid;
		place-items: center;
		min-height: 240px;
	}

	&__canvas {
		width: 100%;
		height: clamp(420px, 62vh, 680px);
		overflow: hidden;
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
		background-color: var(--color-background-dark);
	}

	&--compact &__canvas {
		height: clamp(320px, 46vh, 420px);
	}

	&__legend {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 4);
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
	}

	&__legend-item {
		display: inline-flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 1.5);
	}

	&__swatch {
		display: inline-block;
		width: 24px;
		height: 0;
		border-top: 3px solid var(--color-primary-element);

		&--dashed {
			border-top-style: dashed;
		}
	}

	&__count {
		margin-inline-start: auto;
	}
}
</style>
