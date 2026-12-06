<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type * as MapLibre from 'maplibre-gl'
import type { GeoJSONSource, MapLayerMouseEvent, Map as MapLibreMap } from 'maplibre-gl'
import type { TripPhoto } from '../api/types.ts'

import { n, t } from '@nextcloud/l10n'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { logger } from '../logger.ts'
import { photosWithoutPosition } from '../models/trip.ts'
import { reportError } from '../reportError.ts'
import { loadMapLibre } from '../utils/loadMapLibre.ts'
import { readMapColors } from '../utils/mapColors.ts'
import { PHOTO_CLUSTER_LAYER, PHOTO_CLUSTER_MAX_ZOOM, PHOTO_CLUSTER_OPTIONS, PHOTO_POINT_LAYER, photoLayers, PHOTOS_SOURCE, photosBounds, photosToGeoJson } from '../utils/tripMapData.ts'
import { createThumbnails } from '../utils/tripMapThumbnails.ts'

const props = defineProps<{
	photos: TripPhoto[]
	styleUrl: string
}>()

const emit = defineEmits<{
	open: [photoId: string]
}>()

const FIT_PADDING = 40

/** Photos taken in one spot would otherwise be fitted at the highest zoom. */
const FIT_MAX_ZOOM = 14

const container = ref<HTMLElement | null>(null)
const bounds = computed(() => photosBounds(props.photos))
const unlocatedCount = computed(() => photosWithoutPosition(props.photos))
let map: MapLibreMap | undefined
let destroyed = false

// The container appears once a photo has a position.
watch(container, async (element) => {
	if (element === null || map !== undefined) {
		return
	}
	try {
		await createMap(element)
	} catch (error) {
		reportError(t('tripbook', 'Could not load the map'), error)
	}
})

watch(() => props.photos, () => map?.getSource<GeoJSONSource>(PHOTOS_SOURCE)?.setData(photosToGeoJson(props.photos)))

onBeforeUnmount(() => {
	destroyed = true
	map?.remove()
})

async function createMap(element: HTMLElement): Promise<void> {
	const maplibre = await loadMapLibre()
	if (destroyed) {
		return
	}
	map = new maplibre.Map({ container: element, style: props.styleUrl })
	map.addControl(new maplibre.NavigationControl({ showCompass: false }), 'top-right')
	map.on('load', () => addPhotos(maplibre))
	map.on('error', ({ error }) => logger.error('Map error', { error }))
}

function addPhotos(maplibre: typeof MapLibre): void {
	if (map === undefined) {
		return
	}
	map.addSource(PHOTOS_SOURCE, { type: 'geojson', data: photosToGeoJson(props.photos), ...PHOTO_CLUSTER_OPTIONS })
	photoLayers(readMapColors(getComputedStyle(container.value ?? document.body))).forEach((layer) => map?.addLayer(layer))
	map.on('click', PHOTO_POINT_LAYER, openPhoto)
	map.on('click', PHOTO_CLUSTER_LAYER, openClusterUnder)
	showThumbnails(maplibre, map)
	for (const layer of [PHOTO_CLUSTER_LAYER, PHOTO_POINT_LAYER]) {
		map.on('mouseenter', layer, () => setCursor('pointer'))
		map.on('mouseleave', layer, () => setCursor(''))
	}
	if (bounds.value !== null) {
		map.fitBounds(bounds.value, { padding: FIT_PADDING, maxZoom: FIT_MAX_ZOOM, animate: false })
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
	})
	shownOn.on('moveend', sync)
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

/** Zooms until the cluster splits; photos taken in one spot never do, so the first of them opens. */
async function openCluster(clusterId: number, center: [number, number]): Promise<void> {
	const zoom = await map?.getSource<GeoJSONSource>(PHOTOS_SOURCE)?.getClusterExpansionZoom(clusterId)
	if (zoom === undefined) {
		return
	}
	if (zoom <= PHOTO_CLUSTER_MAX_ZOOM) {
		map?.easeTo({ center, zoom })
		return
	}
	const photoId = await firstPhotoOf(clusterId)
	if (photoId !== undefined) {
		emit('open', photoId)
	}
}

async function firstPhotoOf(clusterId: number): Promise<string | undefined> {
	const [first] = await map?.getSource<GeoJSONSource>(PHOTOS_SOURCE)?.getClusterLeaves(clusterId, 1, 0) ?? []
	const id: unknown = first?.properties?.id
	return typeof id === 'string' ? id : undefined
}

function setCursor(cursor: string): void {
	if (map !== undefined) {
		map.getCanvas().style.cursor = cursor
	}
}
</script>

<template>
	<div class="trip-map">
		<div v-if="bounds" ref="container" class="trip-map__canvas" />
		<p v-if="!bounds && unlocatedCount > 0" class="trip-map__unlocated">
			{{ t('tripbook', 'None of the photos says where it was taken, so there is no map.') }}
		</p>
		<p v-else-if="unlocatedCount > 0" class="trip-map__unlocated">
			{{ n('tripbook', '%n photo without location', '%n photos without location', unlocatedCount) }}
		</p>
	</div>
</template>

<style scoped lang="scss">
.trip-map {
	&__canvas {
		height: clamp(240px, 45vh, 480px);
		border-radius: var(--border-radius-container);
		overflow: hidden;
	}

	// Created by MapLibre markers, outside the template.
	:deep(.trip-map-thumbnail) {
		position: relative;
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

	:deep(.trip-map-thumbnail__count) {
		position: absolute;
		top: calc(var(--default-grid-baseline) * -2);
		inset-inline-end: calc(var(--default-grid-baseline) * -2);
		min-width: calc(var(--default-grid-baseline) * 5);
		padding: 0 var(--default-grid-baseline);
		border-radius: var(--border-radius-pill);
		background: var(--color-primary-element);
		color: var(--color-primary-element-text);
		font-size: var(--font-size-small);
		line-height: calc(var(--default-grid-baseline) * 5);
	}

	&__unlocated {
		margin-top: var(--default-grid-baseline);
		color: var(--color-text-maxcontrast);
	}
}
</style>
