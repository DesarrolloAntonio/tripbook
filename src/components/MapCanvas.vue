<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { GeoJSONSource, MapLayerMouseEvent, Map as MapLibreMap } from 'maplibre-gl'
import type { PlaceSummary } from '../api/types.ts'
import type { MapPosition } from '../models/mapPosition.ts'
import type { LatLon } from '../utils/geo.ts'
import type { PopupPlace } from '../utils/mapPopup.ts'

import { t } from '@nextcloud/l10n'
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import MapOffIcon from 'vue-material-design-icons/MapMarkerOffOutline.vue'
import { photoPreviewUrl } from '../api/photos.ts'
import { logger } from '../logger.ts'
import { reportError } from '../reportError.ts'
import { addCategoryIcons } from '../utils/categoryIcons.ts'
import { travelText } from '../utils/formatTravel.ts'
import { readMapColors } from '../utils/mapColors.ts'
import { CLUSTER_LAYER, CLUSTER_OPTIONS, HOME_SOURCE, mapLayers, PLACES_SOURCE, POINT_LAYER } from '../utils/mapLayers.ts'
import { attachPlacePopup } from '../utils/mapPlacePopup.ts'
import { createPinMarker } from '../utils/pinMarker.ts'
import { placesBounds, placesToGeoJson, pointToGeoJson } from '../utils/placeGeoJson.ts'

const props = defineProps<{
	places: PlaceSummary[]
	home?: { lat: number, lon: number }
	styleUrl: string
	/** Where to start; null fits the places once they are known. */
	initialPosition: MapPosition | null
	/** A small picture of a place: no panning, zooming or controls. */
	staticView?: boolean
	/** Choosing a location: a click or dropping the pin emits `pick`. */
	pickable?: boolean
	/** The chosen location, shown as a draggable marker when pickable. */
	pin?: LatLon | null
}>()

const emit = defineEmits<{
	select: [id: string]
	move: [position: MapPosition]
	pick: [point: LatLon]
}>()

const FIT_PADDING = 40

/** A lone place would otherwise be fitted at the highest zoom. */
const FIT_MAX_ZOOM = 14

const POPUP_COVER_SIZE = 160

const WORLD_VIEW: MapPosition = { lat: 20, lon: 0, zoom: 1 }

const container = ref<HTMLElement | null>(null)
/** MapLibre could not be loaded or started (e.g. no WebGL): the map says so instead. */
const unavailable = ref(false)
let map: MapLibreMap | undefined
let destroyed = false
let styleLoaded = false
let fitPending = props.initialPosition === null
let pinMarker: ReturnType<typeof createPinMarker> | undefined

onMounted(async () => {
	try {
		await createMap()
	} catch (error) {
		unavailable.value = true
		reportError(t('tripbook', 'Could not load the map'), error)
	}
})

async function createMap(): Promise<void> {
	// MapLibre is large: it is fetched with the map, not with the app.
	const [maplibre, worker] = await Promise.all([
		import('maplibre-gl'),
		import('maplibre-gl/dist/maplibre-gl-worker.mjs?url'),
		import('maplibre-gl/dist/maplibre-gl.css'),
	])
	// The build has to ship the worker file itself; by default MapLibre looks for it next to its own chunk.
	maplibre.setWorkerUrl(worker.default)
	if (destroyed || container.value === null) {
		return
	}
	const start = props.initialPosition ?? WORLD_VIEW
	map = new maplibre.Map({ container: container.value, style: props.styleUrl, center: [start.lon, start.lat], zoom: start.zoom, interactive: !props.staticView })
	if (!props.staticView) {
		map.addControl(new maplibre.NavigationControl({ showCompass: false }), 'top-right')
	}
	if (!props.staticView) {
		attachPlacePopup(maplibre, map, POINT_LAYER, describePlace)
	}
	map.on('load', onStyleLoaded)
	map.on('moveend', announcePosition)
	map.on('error', ({ error }) => logger.error('Map error', { error }))
	if (props.pickable) {
		map.on('click', ({ lngLat }) => emit('pick', { lat: lngLat.lat, lon: lngLat.lng }))
		pinMarker = createPinMarker(maplibre, map, (point) => emit('pick', point))
		pinMarker.show(props.pin)
	}
}

onBeforeUnmount(() => {
	destroyed = true
	map?.remove()
})

watch(() => [props.places, props.home], showData)
watch(() => props.pin, (pin) => pinMarker?.show(pin))

function onStyleLoaded(): void {
	if (map === undefined) {
		return
	}
	map.addSource(PLACES_SOURCE, { type: 'geojson', data: placesToGeoJson(props.places), ...CLUSTER_OPTIONS })
	map.addSource(HOME_SOURCE, { type: 'geojson', data: pointToGeoJson(props.home) })
	const colors = readMapColors(getComputedStyle(container.value ?? document.body))
	addCategoryIcons(map, colors.onMarker)
	mapLayers(colors).forEach((layer) => map?.addLayer(layer))

	map.on('click', CLUSTER_LAYER, zoomIntoCluster)
	map.on('click', POINT_LAYER, selectPlace)
	for (const layer of [CLUSTER_LAYER, POINT_LAYER]) {
		map.on('mouseenter', layer, () => setCursor('pointer'))
		map.on('mouseleave', layer, () => setCursor(''))
	}
	styleLoaded = true
	fitPlacesOnce()
}

function showData(): void {
	if (map === undefined || !styleLoaded) {
		return
	}
	map.getSource<GeoJSONSource>(PLACES_SOURCE)?.setData(placesToGeoJson(props.places))
	map.getSource<GeoJSONSource>(HOME_SOURCE)?.setData(pointToGeoJson(props.home))
	fitPlacesOnce()
}

/** Without a saved position, the first places that arrive decide the view. */
function fitPlacesOnce(): void {
	const bounds = placesBounds(props.places)
	if (!fitPending || bounds === null) {
		return
	}
	fitPending = false
	map?.fitBounds(bounds, { padding: FIT_PADDING, maxZoom: FIT_MAX_ZOOM, animate: false })
}

function announcePosition(): void {
	if (map !== undefined) {
		const { lat, lng } = map.getCenter()
		emit('move', { lat, lon: lng, zoom: map.getZoom() })
	}
}

function describePlace(id: string): PopupPlace | undefined {
	const place = props.places.find((candidate) => candidate.id === id)
	return place && {
		name: place.name,
		// Without a home there is no drive time, and the hint to set one would only be noise on hover.
		detail: props.home === undefined ? null : travelText(place.travel, true),
		coverUrl: place.coverPhotoId === null ? null : photoPreviewUrl(place.coverPhotoId, POPUP_COVER_SIZE, POPUP_COVER_SIZE),
	}
}

function selectPlace(event: MapLayerMouseEvent): void {
	const id: unknown = event.features?.[0]?.properties.id
	if (typeof id === 'string') {
		emit('select', id)
	}
}

async function zoomIntoCluster(event: MapLayerMouseEvent): Promise<void> {
	const cluster = event.features?.[0]
	if (map === undefined || cluster?.geometry.type !== 'Point') {
		return
	}
	const zoom = await map.getSource<GeoJSONSource>(PLACES_SOURCE)?.getClusterExpansionZoom(cluster.properties.cluster_id)
	const [lon, lat] = cluster.geometry.coordinates
	if (zoom !== undefined && lon !== undefined && lat !== undefined) {
		map.easeTo({ center: [lon, lat], zoom })
	}
}

function setCursor(cursor: string): void {
	if (map !== undefined) {
		map.getCanvas().style.cursor = cursor
	}
}
</script>

<template>
	<div ref="container" class="map-canvas">
		<NcEmptyContent v-if="unavailable" :name="t('tripbook', 'The map is not available')">
			<template #icon>
				<MapOffIcon />
			</template>
		</NcEmptyContent>
	</div>
</template>

<style scoped lang="scss">
.map-canvas {
	width: 100%;
	height: 100%;
}
</style>

<!-- The popup is built by MapLibre inside the map, outside of this component's scope. -->
<style lang="scss">
.place-popup {
	// The card is only a hint: it must not take the pointer from the place below it (that would flicker).
	pointer-events: none;

	.maplibregl-popup-content {
		padding: 0;
		overflow: hidden;
		border-radius: var(--border-radius-large);
		background-color: var(--color-main-background);
		color: var(--color-main-text);
		box-shadow: 0 2px 8px var(--color-box-shadow);
	}

	.maplibregl-popup-tip {
		border-top-color: var(--color-main-background);
		border-bottom-color: var(--color-main-background);
	}

	.map-popup {
		display: flex;
		flex-direction: column;
		width: calc(var(--default-grid-baseline) * 40);
		max-width: 100%;

		&__cover {
			width: 100%;
			aspect-ratio: 16 / 9;
			object-fit: cover;
		}

		&__name,
		&__detail {
			padding: 0 calc(var(--default-grid-baseline) * 3);
		}

		&__name {
			padding-top: calc(var(--default-grid-baseline) * 2);

			&:last-child {
				padding-bottom: calc(var(--default-grid-baseline) * 2);
			}
		}

		&__detail {
			padding-bottom: calc(var(--default-grid-baseline) * 2);
			color: var(--color-text-maxcontrast);
		}
	}
}
</style>
