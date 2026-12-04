<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { GeoJSONSource, MapLayerMouseEvent, Map as MapLibreMap } from 'maplibre-gl'
import type { TripPhoto } from '../api/types.ts'

import { n, t } from '@nextcloud/l10n'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { logger } from '../logger.ts'
import { photosWithoutPosition } from '../models/trip.ts'
import { reportError } from '../reportError.ts'
import { loadMapLibre } from '../utils/loadMapLibre.ts'
import { readMapColors } from '../utils/mapColors.ts'
import { CLUSTER_OPTIONS } from '../utils/mapLayers.ts'
import { PHOTO_CLUSTER_LAYER, PHOTO_POINT_LAYER, photoLayers, PHOTOS_SOURCE, photosBounds, photosToGeoJson } from '../utils/tripMapData.ts'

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
	map.on('load', addPhotos)
	map.on('error', ({ error }) => logger.error('Map error', { error }))
}

function addPhotos(): void {
	if (map === undefined) {
		return
	}
	map.addSource(PHOTOS_SOURCE, { type: 'geojson', data: photosToGeoJson(props.photos), ...CLUSTER_OPTIONS })
	photoLayers(readMapColors(getComputedStyle(container.value ?? document.body))).forEach((layer) => map?.addLayer(layer))
	map.on('click', PHOTO_POINT_LAYER, openPhoto)
	map.on('click', PHOTO_CLUSTER_LAYER, zoomIntoCluster)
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

async function zoomIntoCluster(event: MapLayerMouseEvent): Promise<void> {
	const cluster = event.features?.[0]
	if (map === undefined || cluster?.geometry.type !== 'Point') {
		return
	}
	const zoom = await map.getSource<GeoJSONSource>(PHOTOS_SOURCE)?.getClusterExpansionZoom(cluster.properties.cluster_id)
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

	&__unlocated {
		margin-top: var(--default-grid-baseline);
		color: var(--color-text-maxcontrast);
	}
}
</style>
