<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { GeoJSONSource, MapLayerMouseEvent, Map as MapLibreMap } from 'maplibre-gl'
import type { MapPosition } from '../models/mapPosition.ts'
import type { LatLon } from '../utils/geo.ts'
import type { MappablePlace } from '../utils/mapPlacePopup.ts'

import { computed, ref, watch } from 'vue'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import FitAllIcon from 'vue-material-design-icons/MapMarkerMultipleOutline.vue'
import MapOffIcon from 'vue-material-design-icons/MapMarkerOffOutline.vue'
import { useMapLibreMap } from '../composables/useMapLibreMap.ts'
import { t } from '../l10n.ts'
import { isSameMapPosition } from '../models/mapPosition.ts'
import { reportError } from '../reportError.ts'
import { useCategoriesStore } from '../stores/categories.ts'
import { addCategoryIcons } from '../utils/categoryIcons.ts'
import { captureCanvasPng } from '../utils/export/exportHelpers.ts'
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
	/** Currently selected place ID (e.g. open in the sidebar): pans it into the visible half of the map. */
	selectedId?: string | null
}>()

const emit = defineEmits<{
	select: [id: string]
	move: [position: MapPosition]
	pick: [point: LatLon]
}>()

const FIT_PADDING = 64

/** A lone place would otherwise be fitted at the highest zoom. */
const FIT_MAX_ZOOM = 14
const SIDEBAR_MIN_CONTAINER_PX = 760
const SIDEBAR_MAX_PADDING_PX = 460

const WORLD_VIEW: MapPosition = { lat: 20, lon: 0, zoom: 1 }

const categories = useCategoriesStore()
const container = ref<HTMLElement | null>(null)
const hasMappedPlaces = computed(() => placesBounds(props.places) !== null)
let styleLoaded = false
let fitPending = props.initialPosition === null
let pinMarker: ReturnType<typeof createPinMarker> | undefined
let hidePopup: (() => void) | undefined

const { map, unavailable, setCursor } = useMapLibreMap({
	container,
	createOptions: () => {
		const start = props.initialPosition ?? WORLD_VIEW
		return {
			style: props.styleUrl,
			center: [start.lon, start.lat],
			zoom: start.zoom,
			interactive: !props.staticView,
			...(props.staticView ? { canvasContextAttributes: { preserveDrawingBuffer: true } } : {}),
		}
	},
	navigation: props.staticView ? false : 'top-right',
	onCreated: (maplibre, instance) => {
		if (!props.staticView) {
			hidePopup = attachPlacePopup(maplibre, instance, POINT_LAYER, (id) => popupPlaceById(props.places, props.home !== undefined, id))
		}
		instance.on('moveend', announcePosition)
		if (props.pickable) {
			instance.on('click', ({ lngLat }) => emit('pick', { lat: lngLat.lat, lon: lngLat.lng }))
			pinMarker = createPinMarker(maplibre, instance, (point) => emit('pick', point))
			pinMarker.show(props.pin)
		}
	},
	onLoad: (_maplibre, instance) => {
		onStyleLoaded(instance)
	},
	onError: (error) => {
		reportError(t('tripbook', 'Could not load the map'), error)
	},
})

const showFitAll = computed(() => !props.staticView && !props.pickable && !unavailable.value && hasMappedPlaces.value)
const showLegend = computed(() => !props.staticView && !props.pickable && !unavailable.value)

// A category recolored or deleted changes the markers of its places.
watch(() => [props.places, props.home, categories.items], showData)
watch(() => props.pin, (pin) => pinMarker?.show(pin))
watch(() => props.lookAt, goTo)
watch(() => props.selectedId, focusSelected)

function onStyleLoaded(instance: MapLibreMap): void {
	instance.addSource(PLACES_SOURCE, { type: 'geojson', data: placesToGeoJson(props.places, categories.lookOf), ...CLUSTER_OPTIONS })
	instance.addSource(HOME_SOURCE, { type: 'geojson', data: pointToGeoJson(props.home) })
	const colors = readMapColors(getComputedStyle(container.value ?? document.body))
	addCategoryIcons(instance, colors.onMarker)
	mapLayers(colors).forEach((layer) => instance.addLayer(layer))

	instance.on('click', CLUSTER_LAYER, zoomIntoCluster)
	instance.on('click', POINT_LAYER, selectPlace)
	for (const layer of [CLUSTER_LAYER, POINT_LAYER]) {
		instance.on('mouseenter', layer, () => setCursor('pointer'))
		instance.on('mouseleave', layer, () => setCursor(''))
	}
	styleLoaded = true
	fitPlacesOnce()
	focusSelected(props.selectedId)
}

function showData(): void {
	if (map.value === undefined || !styleLoaded) {
		return
	}
	// The place under the pointer may be gone from the new list.
	hidePopup?.()
	map.value.getSource<GeoJSONSource>(PLACES_SOURCE)?.setData(placesToGeoJson(props.places, categories.lookOf))
	map.value.getSource<GeoJSONSource>(HOME_SOURCE)?.setData(pointToGeoJson(props.home))
	fitPlacesOnce()
}

/** Without a saved position, the first places that arrive decide the view. */
function fitPlacesOnce(): void {
	const bounds = placesBounds(props.places)
	if (!fitPending || bounds === null) {
		return
	}
	fitPending = false
	map.value?.fitBounds(bounds, { padding: FIT_PADDING, maxZoom: FIT_MAX_ZOOM, animate: false })
}

/** Re-frames all currently shown places on demand, even when a saved map position was restored. */
function fitAllPlaces(): void {
	const bounds = placesBounds(props.places)
	if (bounds === null) {
		return
	}
	fitPending = false
	map.value?.fitBounds(bounds, { padding: FIT_PADDING, maxZoom: FIT_MAX_ZOOM })
}

function currentPosition(view: MapLibreMap): MapPosition {
	const { lat, lng } = view.getCenter()
	return { lat, lon: lng, zoom: view.getZoom() }
}

function announcePosition(): void {
	if (map.value !== undefined) {
		emit('move', currentPosition(map.value))
	}
}

/** Not when the position is the map's own, coming back from whoever keeps it. */
function goTo(position: MapPosition | null | undefined): void {
	if (map.value === undefined || position === null || position === undefined || isSameMapPosition(position, currentPosition(map.value))) {
		return
	}
	// The places must not take the view back when they arrive.
	fitPending = false
	map.value.jumpTo({ center: [position.lon, position.lat], zoom: position.zoom })
}

function selectPlace(event: MapLayerMouseEvent): void {
	const id: unknown = event.features?.[0]?.properties.id
	if (typeof id === 'string') {
		emit('select', id)
	}
}

/** Keeps a selected place visible to the left of the open sidebar instead of hidden behind it. */
function focusSelected(id: string | null | undefined): void {
	if (map.value === undefined || !styleLoaded || id === null || id === undefined) {
		return
	}
	const place = props.places.find((candidate) => candidate.id === id)
	if (place === undefined || place.latitude === null || place.longitude === null) {
		return
	}
	const width = container.value?.clientWidth ?? 0
	const rightPadding = width >= SIDEBAR_MIN_CONTAINER_PX
		? Math.min(SIDEBAR_MAX_PADDING_PX, Math.round(width * 0.45))
		: FIT_PADDING
	map.value.easeTo({
		center: [place.longitude, place.latitude],
		padding: { top: FIT_PADDING, bottom: FIT_PADDING, left: FIT_PADDING, right: rightPadding },
	})
}

async function zoomIntoCluster(event: MapLayerMouseEvent): Promise<void> {
	const cluster = event.features?.[0]
	if (map.value === undefined || cluster?.geometry.type !== 'Point') {
		return
	}
	const zoom = await map.value.getSource<GeoJSONSource>(PLACES_SOURCE)?.getClusterExpansionZoom(cluster.properties.cluster_id)
	const [lon, lat] = cluster.geometry.coordinates
	if (zoom !== undefined && lon !== undefined && lat !== undefined) {
		map.value.easeTo({ center: [lon, lat], zoom })
	}
}
async function captureImage(): Promise<string | null> {
	if (unavailable.value || !hasMappedPlaces.value) {
		return null
	}
	const deadline = Date.now() + 8000
	while (map.value === undefined && !unavailable.value && Date.now() < deadline) {
		await new Promise<void>((resolve) => window.setTimeout(resolve, 60))
	}
	const instance = map.value
	if (instance === undefined || unavailable.value) {
		return null
	}
	const remaining = Math.max(250, deadline - Date.now())
	const isLoaded = typeof instance.loaded === 'function' ? instance.loaded() : styleLoaded
	if (!styleLoaded || !isLoaded) {
		await new Promise<void>((resolve) => {
			let done = false
			let timer = 0
			const finish = (): void => {
				if (done) {
					return
				}
				done = true
				window.clearTimeout(timer)
				resolve()
			}
			timer = window.setTimeout(finish, remaining)
			instance.once('idle', finish)
			instance.once('load', finish)
		})
	}
	await new Promise<void>((resolve) => {
		const timer = window.setTimeout(resolve, 400)
		instance.once('render', () => {
			window.clearTimeout(timer)
			resolve()
		})
		if (typeof instance.triggerRepaint === 'function') {
			instance.triggerRepaint()
		}
	})
	return captureCanvasPng(container.value)
}

defineExpose({ captureImage })
</script>

<template>
	<div class="map-canvas">
		<div ref="container" class="map-canvas__surface">
			<NcEmptyContent v-if="unavailable" :name="t('tripbook', 'The map is not available')">
				<template #icon>
					<MapOffIcon />
				</template>
			</NcEmptyContent>
		</div>
		<button
			v-if="showFitAll"
			type="button"
			class="map-canvas__fit"
			:aria-label="t('tripbook', 'Show all places on map')"
			@click="fitAllPlaces">
			<FitAllIcon :size="18" aria-hidden="true" />
			<span>{{ t('tripbook', 'Show all') }}</span>
		</button>
		<ul v-if="showLegend" class="map-canvas__legend" :aria-label="t('tripbook', 'Map legend')">
			<li class="map-canvas__legend-item">
				<span class="map-canvas__swatch map-canvas__swatch--planned" aria-hidden="true" />
				<span>{{ t('tripbook', 'Planned') }}</span>
			</li>
			<li class="map-canvas__legend-item">
				<span class="map-canvas__swatch map-canvas__swatch--visited" aria-hidden="true" />
				<span>{{ t('tripbook', 'Visited') }}</span>
			</li>
			<li v-if="home !== undefined" class="map-canvas__legend-item">
				<span class="map-canvas__swatch map-canvas__swatch--home" aria-hidden="true" />
				<span>{{ t('tripbook', 'Home') }}</span>
			</li>
		</ul>
	</div>
</template>

<style scoped lang="scss">
.map-canvas {
	position: relative;
	width: 100%;
	height: 100%;

	&__surface {
		width: 100%;
		height: 100%;
	}

	&__fit {
		position: absolute;
		top: calc(var(--default-grid-baseline) * 2.5);
		inset-inline-start: calc(var(--default-grid-baseline) * 2.5);
		z-index: 2;
		display: inline-flex;
		align-items: center;
		gap: var(--default-grid-baseline);
		min-height: 32px;
		margin: 0;
		padding: 0 calc(var(--default-grid-baseline) * 2.5);
		border: 1px solid var(--color-border-dark);
		border-radius: var(--border-radius-pill);
		background-color: var(--color-main-background);
		color: var(--color-main-text);
		box-shadow: 0 1px 4px rgba(0, 0, 0, 0.16);
		font: inherit;
		font-size: var(--font-size-small);
		font-weight: 600;
		cursor: pointer;

		&:hover {
			background-color: var(--color-background-hover);
		}
	}

	&__legend {
		position: absolute;
		bottom: calc(var(--default-grid-baseline) * 2.5);
		inset-inline-start: calc(var(--default-grid-baseline) * 2.5);
		z-index: 2;
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 3);
		margin: 0;
		padding: calc(var(--default-grid-baseline) * 1.5) calc(var(--default-grid-baseline) * 3);
		list-style: none;
		border: 1px solid var(--color-border-dark);
		border-radius: var(--border-radius-pill);
		background-color: var(--color-main-background);
		color: var(--color-main-text);
		box-shadow: 0 1px 4px rgba(0, 0, 0, 0.16);
		font-size: var(--font-size-small);
	}

	&__legend-item {
		display: inline-flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 1.5);
	}

	&__swatch {
		display: inline-block;
		width: 12px;
		height: 12px;
		border: 2px solid var(--color-primary-element-text, #fff);
		border-radius: 50%;
		box-sizing: border-box;

		&--planned {
			background-color: var(--color-primary-element, #0082c9);
		}

		&--visited {
			background-color: var(--color-element-success, #2d7b41);
			box-shadow: 0 0 0 2px var(--color-element-success, #2d7b41);
		}

		&--home {
			background-color: var(--color-element-warning, #a37200);
		}
	}
}
</style>

<style lang="scss">
@use '../styles/map-popup.scss';
</style>
