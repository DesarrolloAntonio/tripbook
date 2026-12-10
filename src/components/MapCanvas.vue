<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { GeoJSONSource, MapLayerMouseEvent, Map as MapLibreMap } from 'maplibre-gl'
import type { MapPosition } from '../models/mapPosition.ts'
import type { LatLon } from '../utils/geo.ts'
import type { MappablePlace } from '../utils/mapPlacePopup.ts'

import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import MapOffIcon from 'vue-material-design-icons/MapMarkerOffOutline.vue'
import { t } from '../l10n.ts'
import { logger } from '../logger.ts'
import { isSameMapPosition } from '../models/mapPosition.ts'
import { reportError } from '../reportError.ts'
import { useCategoriesStore } from '../stores/categories.ts'
import { addCategoryIcons } from '../utils/categoryIcons.ts'
import { ignoreMissingStyleImages, loadMapLibre } from '../utils/loadMapLibre.ts'
import { readMapColors } from '../utils/mapColors.ts'
import { CLUSTER_LAYER, CLUSTER_OPTIONS, HOME_SOURCE, mapLayers, PLACES_SOURCE, POINT_LAYER } from '../utils/mapLayers.ts'
import { attachPlacePopup, popupPlaceById } from '../utils/mapPlacePopup.ts'
import { createPinMarker } from '../utils/pinMarker.ts'
import { placesBounds, placesToGeoJson, pointToGeoJson } from '../utils/placeGeoJson.ts'

const props = defineProps<{
	places: MappablePlace[]
	home?: { lat: number, lon: number }
	styleUrl: string
	/** Where to start; null fits the places once they are known. */
	initialPosition: MapPosition | null
	/** Where to look from then on: the map goes there whenever this changes to another view than its own. */
	lookAt?: MapPosition | null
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

const WORLD_VIEW: MapPosition = { lat: 20, lon: 0, zoom: 1 }

const categories = useCategoriesStore()
const container = ref<HTMLElement | null>(null)
/** MapLibre could not be loaded or started (e.g. no WebGL): the map says so instead. */
const unavailable = ref(false)
let map: MapLibreMap | undefined
let destroyed = false
let styleLoaded = false
let fitPending = props.initialPosition === null
let pinMarker: ReturnType<typeof createPinMarker> | undefined
let hidePopup: (() => void) | undefined

onMounted(async () => {
	try {
		await createMap()
	} catch (error) {
		unavailable.value = true
		reportError(t('tripbook', 'Could not load the map'), error)
	}
})

async function createMap(): Promise<void> {
	const maplibre = await loadMapLibre()
	if (destroyed || container.value === null) {
		return
	}
	const start = props.initialPosition ?? WORLD_VIEW
	map = new maplibre.Map({ container: container.value, style: props.styleUrl, center: [start.lon, start.lat], zoom: start.zoom, interactive: !props.staticView })
	ignoreMissingStyleImages(map)
	if (!props.staticView) {
		map.addControl(new maplibre.NavigationControl({ showCompass: false }), 'top-right')
		hidePopup = attachPlacePopup(maplibre, map, POINT_LAYER, (id) => popupPlaceById(props.places, props.home !== undefined, id))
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

// A category recolored or deleted changes the markers of its places.
watch(() => [props.places, props.home, categories.items], showData)
watch(() => props.pin, (pin) => pinMarker?.show(pin))
watch(() => props.lookAt, goTo)

function onStyleLoaded(): void {
	if (map === undefined) {
		return
	}
	map.addSource(PLACES_SOURCE, { type: 'geojson', data: placesToGeoJson(props.places, categories.lookOf), ...CLUSTER_OPTIONS })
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
	// The place under the pointer may be gone from the new list.
	hidePopup?.()
	map.getSource<GeoJSONSource>(PLACES_SOURCE)?.setData(placesToGeoJson(props.places, categories.lookOf))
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

function currentPosition(view: MapLibreMap): MapPosition {
	const { lat, lng } = view.getCenter()
	return { lat, lon: lng, zoom: view.getZoom() }
}

function announcePosition(): void {
	if (map !== undefined) {
		emit('move', currentPosition(map))
	}
}

/** Not when the position is the map's own, coming back from whoever keeps it. */
function goTo(position: MapPosition | null | undefined): void {
	if (map === undefined || position === null || position === undefined || isSameMapPosition(position, currentPosition(map))) {
		return
	}
	// The places must not take the view back when they arrive.
	fitPending = false
	map.jumpTo({ center: [position.lon, position.lat], zoom: position.zoom })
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

<style lang="scss">
@use '../styles/map-popup.scss';
</style>
