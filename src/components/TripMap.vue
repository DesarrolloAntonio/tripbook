<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type * as MapLibre from 'maplibre-gl'
import type { GeoJSONSource, MapLayerMouseEvent, Map as MapLibreMap } from 'maplibre-gl'
import type { TripPhoto, TripRoute } from '../api/types.ts'
import type { TripStop } from '../models/tripStops.ts'

import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import { useMapLibreMap } from '../composables/useMapLibreMap.ts'
import { n, t } from '../l10n.ts'
import { photosWithoutPosition } from '../models/trip.ts'
import { reportError } from '../reportError.ts'
import { captureCanvasPng } from '../utils/export/exportHelpers.ts'
import { readMapColors } from '../utils/mapColors.ts'
import { stopTitle } from '../utils/stopLabels.ts'
import { PHOTO_CLUSTER_LAYER, PHOTO_CLUSTER_MAX_ZOOM, PHOTO_CLUSTER_OPTIONS, PHOTO_POINT_LAYER, photoLayers, PHOTOS_SOURCE, photosToGeoJson, tripMapBounds } from '../utils/tripMapData.ts'
import { createThumbnails } from '../utils/tripMapThumbnails.ts'
import { ROUTE_SOURCE, routeLayers, routeToGeoJson } from '../utils/tripRouteLayers.ts'
import { createStopMarkers } from '../utils/tripStopMarkers.ts'

const props = defineProps<{
	photos: TripPhoto[]
	/** The stops to number on the map; those without a position are left out. */
	stops: TripStop[]
	/** The way between the stops. */
	route: TripRoute
	styleUrl: string
	/** Changing this key refits the map to the current photos (e.g. when filtering by day). */
	focusKey?: string
	previewUrl?: (id: string, width: number, height: number) => string
	/** Hides the owner-oriented "N photos without location" notice (e.g. on public shared trips). */
	hideUnlocatedNotice?: boolean
	/** Temporarily sizes the canvas to paper width before window.print(). */
	printing?: boolean
}>()

const emit = defineEmits<{
	open: [photoId: string]
	openCluster: [photoIds: string[]]
	openStop: [stopId: string]
}>()

const FIT_PADDING = { top: 72, right: 56, bottom: 72, left: 56 }
const PRINT_RENDER_TIMEOUT_MS = 250
const MAP_CAPTURE_TIMEOUT_MS = 8000

/** Photos taken in one spot would otherwise be fitted at the highest zoom. */
const FIT_MAX_ZOOM = 14
const FOCUS_STOP_ZOOM = 15
const FOCUS_PHOTO_ZOOM = 16

const root = ref<HTMLElement | null>(null)
const container = ref<HTMLElement | null>(null)
const focusedStopId = ref<string | null>(null)
const focusedStop = computed(() => props.stops.find((stop) => stop.stop.id === focusedStopId.value) ?? null)
const bounds = computed(() => tripMapBounds(props.photos, props.stops))
const boundsKey = computed(() => bounds.value === null ? '' : bounds.value.flat().join(','))
const unlocatedCount = computed(() => photosWithoutPosition(props.photos))
let showStops: ((stops: TripStop[], activeStopId?: string | null) => void) | undefined

// The container appears once a photo has a position, and goes away on a day with none.
const { map, setCursor } = useMapLibreMap({
	container,
	// Keep the WebGL drawing buffer so printing / Save as PDF renders the map instead of a blank box.
	createOptions: () => ({
		style: props.styleUrl,
		attributionControl: { compact: true },
		cooperativeGestures: true,
		canvasContextAttributes: { preserveDrawingBuffer: true },
	}),
	navigation: 'top-right',
	onLoad: (maplibre, instance) => addTrip(maplibre, instance),
	onCleanup: () => {
		showStops = undefined
	},
	onError: (error) => {
		reportError(t('tripbook', 'Could not load the map'), error)
	},
})

watch(() => props.photos, () => map.value?.getSource<GeoJSONSource>(PHOTOS_SOURCE)?.setData(photosToGeoJson(props.photos)))
watch(() => props.route, () => map.value?.getSource<GeoJSONSource>(ROUTE_SOURCE)?.setData(routeToGeoJson(props.route)))
watch([() => props.stops, focusedStopId], () => {
	if (focusedStopId.value !== null && !props.stops.some((stop) => stop.stop.id === focusedStopId.value)) {
		focusedStopId.value = null
	}
	showStops?.(props.stops, focusedStopId.value)
})
watch([() => props.focusKey, boundsKey], () => {
	focusedStopId.value = null
	if (map.value !== undefined && bounds.value !== null) {
		map.value.fitBounds(bounds.value, { padding: FIT_PADDING, maxZoom: FIT_MAX_ZOOM })
	}
})

watch(() => props.printing, async (isPrinting, wasPrinting) => {
	if (wasPrinting && !isPrinting && map.value !== undefined && bounds.value !== null) {
		await nextTick()
		map.value.resize()
		map.value.fitBounds(bounds.value, { padding: FIT_PADDING, maxZoom: FIT_MAX_ZOOM, animate: false })
	}
})

function refitForPrint(): void {
	if (document.body.classList.contains('tripbook-printing-dossier')) {
		return
	}
	// Apply print dimensions synchronously so browser shortcuts (Ctrl+P / Cmd+P)
	// measure and refit the map before the browser snapshots the page.
	root.value?.classList.add('trip-map--printing')
	if (map.value !== undefined && bounds.value !== null) {
		map.value.resize()
		map.value.fitBounds(bounds.value, { padding: FIT_PADDING, maxZoom: FIT_MAX_ZOOM, animate: false })
	}
}

function restoreAfterPrint(): void {
	if (document.body.classList.contains('tripbook-printing-dossier')) {
		return
	}
	root.value?.classList.remove('trip-map--printing')
	if (map.value !== undefined && bounds.value !== null) {
		map.value.resize()
		map.value.fitBounds(bounds.value, { padding: FIT_PADDING, maxZoom: FIT_MAX_ZOOM, animate: false })
	}
}

/** Resizes and refits the map at print dimensions, waiting briefly for one rendered frame. */
async function prepareForPrint(): Promise<void> {
	if (map.value === undefined || bounds.value === null) {
		return
	}
	await nextTick()
	const currentMap = map.value
	const rendered = new Promise<void>((resolve) => {
		const timer = window.setTimeout(resolve, PRINT_RENDER_TIMEOUT_MS)
		currentMap.once('render', () => {
			window.clearTimeout(timer)
			resolve()
		})
	})
	currentMap.resize()
	currentMap.fitBounds(bounds.value, { padding: FIT_PADDING, maxZoom: FIT_MAX_ZOOM, animate: false })
	await rendered
}

function easeToPoint(lon: number, lat: number, minZoom: number): void {
	if (map.value === undefined) {
		return
	}
	const currentZoom = typeof map.value.getZoom === 'function' ? map.value.getZoom() : 0
	map.value.easeTo({ center: [lon, lat], zoom: Math.max(currentZoom, minZoom) })
}

function scrollMapIntoView(): void {
	root.value?.scrollIntoView?.({ behavior: 'smooth', block: 'center' })
	if (typeof requestAnimationFrame === 'function') {
		requestAnimationFrame(() => {
			root.value?.scrollIntoView?.({ behavior: 'smooth', block: 'center' })
		})
	}
}

/** Centers the map on a stop; when requested from the timeline, also scrolls the map into view. */
function focusStop(stopId: string, scrollIntoView = true): void {
	const stop = props.stops.find((candidate) => candidate.stop.id === stopId)
	if (stop?.position === null || stop === undefined) {
		return
	}
	focusedStopId.value = stopId
	if (scrollIntoView) {
		scrollMapIntoView()
	}
	easeToPoint(stop.position.lon, stop.position.lat, FOCUS_STOP_ZOOM)
}

/** Centers the map on an arbitrary photo coordinate and scrolls the map into view. */
function focusPoint(lat: number, lon: number): void {
	focusedStopId.value = null
	scrollMapIntoView()
	easeToPoint(lon, lat, FOCUS_PHOTO_ZOOM)
}

function goToFocusedStop(): void {
	if (focusedStopId.value === null) {
		return
	}
	const id = focusedStopId.value
	focusedStopId.value = null
	emit('openStop', id)
}

async function waitForMapReady(timeoutMs = MAP_CAPTURE_TIMEOUT_MS): Promise<MapLibreMap | null> {
	const deadline = Date.now() + timeoutMs
	while (map.value === undefined && Date.now() < deadline) {
		await new Promise<void>((resolve) => window.setTimeout(resolve, 60))
	}
	const instance = map.value
	if (instance === undefined) {
		return null
	}
	const remaining = Math.max(250, deadline - Date.now())
	const isLoaded = typeof instance.loaded === 'function' ? instance.loaded() : true
	if (!isLoaded) {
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
	// Ensure one fresh WebGL frame is painted before reading the drawing buffer.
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
	return instance
}

async function captureImage(): Promise<string | null> {
	if (bounds.value === null) {
		return null
	}
	const instance = await waitForMapReady()
	if (instance === null) {
		return null
	}
	return captureCanvasPng(root.value)
}

defineExpose({ prepareForPrint, focusStop, focusPoint, captureImage })

onMounted(() => {
	window.addEventListener('beforeprint', refitForPrint)
	window.addEventListener('afterprint', restoreAfterPrint)
})

onBeforeUnmount(() => {
	window.removeEventListener('beforeprint', refitForPrint)
	window.removeEventListener('afterprint', restoreAfterPrint)
})

/** The route goes in first, so that the photos are drawn over it. */
function addTrip(maplibre: typeof MapLibre, instance: MapLibreMap): void {
	const colors = readMapColors(getComputedStyle(container.value ?? document.body))
	instance.addSource(ROUTE_SOURCE, { type: 'geojson', data: routeToGeoJson(props.route) })
	instance.addSource(PHOTOS_SOURCE, { type: 'geojson', data: photosToGeoJson(props.photos), ...PHOTO_CLUSTER_OPTIONS })
	for (const layer of [...routeLayers(colors), ...photoLayers()]) {
		instance.addLayer(layer)
	}
	showStops = createStopMarkers(maplibre, instance, (stopId) => focusStop(stopId, false))
	showStops(props.stops, focusedStopId.value)
	instance.on('click', PHOTO_POINT_LAYER, openPhoto)
	instance.on('click', PHOTO_CLUSTER_LAYER, openClusterUnder)
	showThumbnails(maplibre, instance)
	for (const layer of [PHOTO_CLUSTER_LAYER, PHOTO_POINT_LAYER]) {
		instance.on('mouseenter', layer, () => setCursor('pointer'))
		instance.on('mouseleave', layer, () => setCursor(''))
	}
	if (bounds.value !== null) {
		instance.fitBounds(bounds.value, { padding: FIT_PADDING, maxZoom: FIT_MAX_ZOOM, animate: false })
	}
}

function openPhoto(event: MapLayerMouseEvent): void {
	const id: unknown = event.features?.[0]?.properties.id
	if (typeof id === 'string') {
		emit('open', id)
	}
}

/** The dots stay under the thumbnails and take the clicks where a photo has no preview. */
function showThumbnails(maplibre: typeof MapLibre, shownOn: MapLibreMap): void {
	const sync = createThumbnails(maplibre, shownOn, {
		openPhoto: (photoId) => emit('open', photoId),
		openCluster,
		photoOfCluster: firstPhotoOf,
		previewUrl: props.previewUrl,
	})
	shownOn.on('moveend', sync)
	shownOn.on('idle', sync)
	shownOn.on('sourcedata', (event) => {
		if (event.sourceId === PHOTOS_SOURCE && event.isSourceLoaded) {
			sync()
		}
	})
}

async function openClusterUnder(event: MapLayerMouseEvent): Promise<void> {
	const cluster = event.features?.[0]
	const [lon, lat] = cluster?.geometry.type === 'Point' ? cluster.geometry.coordinates : []
	if (cluster !== undefined && lon !== undefined && lat !== undefined) {
		await openCluster(Number(cluster.properties.cluster_id), [lon, lat])
	}
}

/** Zooms until the cluster splits; photos taken in one spot never do, so all of them open in the lightbox. */
async function openCluster(clusterId: number, center: [number, number]): Promise<void> {
	const zoom = await map.value?.getSource<GeoJSONSource>(PHOTOS_SOURCE)?.getClusterExpansionZoom(clusterId)
	if (zoom === undefined) {
		return
	}
	if (zoom <= PHOTO_CLUSTER_MAX_ZOOM) {
		map.value?.easeTo({ center, zoom })
		return
	}
	const photoIds = await photosOfCluster(clusterId)
	if (photoIds.length === 1) {
		emit('open', photoIds[0]!)
	} else if (photoIds.length > 1) {
		emit('openCluster', photoIds)
	}
}

async function firstPhotoOf(clusterId: number): Promise<string | undefined> {
	const [first] = await map.value?.getSource<GeoJSONSource>(PHOTOS_SOURCE)?.getClusterLeaves(clusterId, 1, 0) ?? []
	const id: unknown = first?.properties?.id
	return typeof id === 'string' ? id : undefined
}

async function photosOfCluster(clusterId: number): Promise<string[]> {
	const leaves = await map.value?.getSource<GeoJSONSource>(PHOTOS_SOURCE)?.getClusterLeaves(clusterId, Infinity, 0) ?? []
	return leaves
		.map((leaf) => leaf.properties?.id)
		.filter((id): id is string => typeof id === 'string')
}
</script>

<template>
	<div ref="root" class="trip-map" :class="{ 'trip-map--printing': props.printing }">
		<div v-if="bounds" class="trip-map__frame">
			<div ref="container" class="trip-map__canvas" />
			<div v-if="focusedStop && !props.printing" class="trip-map__focus-bar" role="status">
				<span class="trip-map__focus-number">{{ focusedStop.number }}</span>
				<span class="trip-map__focus-title">{{ stopTitle(focusedStop) }}</span>
				<button type="button" class="trip-map__focus-go" @click="goToFocusedStop">
					{{ t('tripbook', 'Go to stop') }}
				</button>
				<button
					type="button"
					class="trip-map__focus-close"
					:aria-label="t('tripbook', 'Close')"
					@click="focusedStopId = null">
					<CloseIcon :size="16" title="" aria-hidden="true" />
				</button>
			</div>
		</div>
		<p v-if="!props.hideUnlocatedNotice && !bounds && unlocatedCount > 0" class="trip-map__unlocated">
			{{ t('tripbook', 'None of the photos says where it was taken, so there is no map.') }}
		</p>
		<p v-else-if="!props.hideUnlocatedNotice && unlocatedCount > 0" class="trip-map__unlocated">
			{{ n('tripbook', '%n photo without location', '%n photos without location', unlocatedCount) }}
		</p>
	</div>
</template>

<style scoped lang="scss">
.trip-map {
	&__frame {
		position: relative;
	}

	&__canvas {
		position: relative;
		isolation: isolate;
		height: clamp(240px, 45vh, 480px);
		border-radius: var(--border-radius-container);
		overflow: hidden;
	}

	&__focus-bar {
		position: absolute;
		bottom: calc(var(--default-grid-baseline) * 3);
		inset-inline-start: 50%;
		z-index: 3;
		display: inline-flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
		max-width: calc(100% - var(--default-grid-baseline) * 6);
		padding: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 2);
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-pill);
		background: var(--color-main-background);
		color: var(--color-main-text);
		box-shadow: 0 2px 10px var(--color-box-shadow);
		transform: translateX(-50%);
	}

	&__focus-number {
		flex-shrink: 0;
		min-width: calc(var(--default-grid-baseline) * 6);
		padding: 0 var(--default-grid-baseline);
		border-radius: var(--border-radius-pill);
		background: var(--color-primary-element);
		color: var(--color-primary-element-text);
		font-size: var(--font-size-small);
		font-weight: bold;
		line-height: calc(var(--default-grid-baseline) * 5);
		text-align: center;
	}

	&__focus-title {
		overflow: hidden;
		font-weight: 600;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	&__focus-go {
		flex-shrink: 0;
		padding: 2px calc(var(--default-grid-baseline) * 2);
		border: none;
		border-radius: var(--border-radius-pill);
		background: var(--color-primary-element);
		color: var(--color-primary-element-text);
		font: inherit;
		font-size: var(--font-size-small);
		font-weight: 600;
		cursor: pointer;

		&:hover {
			background: var(--color-primary-element-hover, var(--color-primary-element));
		}
	}

	&__focus-close {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		flex-shrink: 0;
		width: 24px;
		height: 24px;
		padding: 0;
		border: none;
		border-radius: var(--border-radius-pill);
		background: transparent;
		color: var(--color-text-maxcontrast);
		cursor: pointer;

		&:hover {
			background: var(--color-background-hover);
			color: var(--color-main-text);
		}
	}

	&--printing &__canvas {
		width: 680px;
		max-width: 100%;
		height: 320px;
	}

	// Created by MapLibre markers, outside the template. MapLibre positions them (absolute):
	// setting a position here would leave them in the flow, each pushed aside by the one before.
	:deep(.trip-map-thumbnail) {
		width: var(--default-clickable-area);
		height: var(--default-clickable-area);
		padding: 0;
		margin: 0;
		border: 2px solid var(--color-main-background);
		border-radius: var(--border-radius-element);
		background: var(--color-background-dark);
		box-shadow: 0 1px 4px var(--color-box-shadow);
		cursor: pointer;

		img {
			display: block;
			width: 100%;
			height: 100%;
			border-radius: inherit;
			object-fit: cover;
		}

		&[hidden] {
			display: none;
		}
	}

	:deep(.trip-map-stop) {
		min-width: calc(var(--default-grid-baseline) * 6);
		padding: 0 var(--default-grid-baseline);
		margin: 0;
		border: 2px solid var(--color-primary-element-text);
		border-radius: var(--border-radius-pill);
		background: var(--color-primary-element);
		color: var(--color-primary-element-text);
		box-shadow: 0 1px 4px var(--color-box-shadow);
		font-size: var(--font-size-small);
		font-weight: bold;
		line-height: calc(var(--default-grid-baseline) * 5);
		cursor: pointer;
		transition: transform 0.15s ease, box-shadow 0.15s ease;

		&.trip-map-stop--active {
			z-index: 2;
			transform: scale(1.2);
			box-shadow: 0 0 0 3px var(--color-primary-element-light), 0 2px 8px var(--color-box-shadow);
		}
	}

	:deep(.trip-map-thumbnail__count) {
		position: absolute;
		top: calc(var(--default-grid-baseline) * -2);
		inset-inline-end: calc(var(--default-grid-baseline) * -2);
		display: inline-flex;
		align-items: center;
		gap: 3px;
		min-width: calc(var(--default-grid-baseline) * 5);
		padding: 0 5px;
		border: 1px solid rgb(255 255 255 / 25%);
		border-radius: var(--border-radius-pill);
		background: rgb(28 28 30 / 88%);
		color: #fff;
		box-shadow: 0 1px 3px rgb(0 0 0 / 35%);
		font-size: var(--font-size-small);
		font-weight: 600;
		line-height: calc(var(--default-grid-baseline) * 5);
	}

	:deep(.trip-map-thumbnail__count-icon) {
		flex-shrink: 0;
	}

	&__unlocated {
		margin-top: var(--default-grid-baseline);
		color: var(--color-text-maxcontrast);
	}
}
</style>
