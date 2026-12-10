<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { GeoJSONSource, Map as MapLibreMap, Marker as MapLibreMarker } from 'maplibre-gl'
import type { TripRoute } from '../api/types.ts'

import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { logger } from '../logger.ts'
import { ignoreMissingStyleImages, loadMapLibre } from '../utils/loadMapLibre.ts'
import { readMapColors } from '../utils/mapColors.ts'
import { ROUTE_SOURCE, routeLayers, routeToGeoJson } from '../utils/tripRouteLayers.ts'

const props = defineProps<{
	latitude: number
	longitude: number
	styleUrl: string
	route?: TripRoute | null
}>()

const INITIAL_ZOOM = 15

const container = ref<HTMLElement | null>(null)
let map: MapLibreMap | undefined
let marker: MapLibreMarker | undefined
let destroyed = false

function collapseAttribution(): void {
	const attribution = container.value?.querySelector('.maplibregl-ctrl-attrib')
	if (attribution !== null && attribution !== undefined) {
		attribution.classList.remove('maplibregl-compact-show')
		attribution.removeAttribute('open')
	}
}

onMounted(async () => {
	if (container.value === null) {
		return
	}
	try {
		const maplibre = await loadMapLibre()
		if (destroyed || container.value === null) {
			return
		}
		map = new maplibre.Map({
			container: container.value,
			style: props.styleUrl,
			center: [props.longitude, props.latitude],
			zoom: INITIAL_ZOOM,
			attributionControl: { compact: true },
		})
		ignoreMissingStyleImages(map)
		const dot = document.createElement('div')
		dot.className = 'lightbox-minimap__pin'
		marker = new maplibre.Marker({ element: dot })
			.setLngLat([props.longitude, props.latitude])
			.addTo(map)
		map.on('load', () => {
			collapseAttribution()
			if (map === undefined || props.route === undefined || props.route === null) {
				return
			}
			const colors = readMapColors(getComputedStyle(container.value ?? document.body))
			map.addSource(ROUTE_SOURCE, { type: 'geojson', data: routeToGeoJson(props.route) })
			for (const layer of routeLayers(colors)) {
				map.addLayer(layer)
			}
		})
		map.once('idle', collapseAttribution)
		map.on('error', ({ error }) => logger.error('Lightbox minimap error', { error }))
	} catch (error) {
		logger.error('Could not load lightbox minimap', { error })
	}
})

watch([() => props.latitude, () => props.longitude], ([lat, lon]) => {
	marker?.setLngLat([lon, lat])
	map?.easeTo({ center: [lon, lat], duration: 350 })
})

watch(() => props.route, (route) => {
	if (route !== undefined && route !== null) {
		map?.getSource<GeoJSONSource>(ROUTE_SOURCE)?.setData(routeToGeoJson(route))
	}
})

onBeforeUnmount(() => {
	destroyed = true
	marker?.remove()
	map?.remove()
})
</script>

<template>
	<div ref="container" class="lightbox-minimap" />
</template>

<style scoped lang="scss">
.lightbox-minimap {
	position: relative;
	isolation: isolate;
	width: 100%;
	height: 220px;
	border-radius: var(--border-radius-large);
	overflow: hidden;

	:deep(.lightbox-minimap__pin) {
		width: 16px;
		height: 16px;
		border: 3px solid #fff;
		border-radius: 50%;
		background: var(--color-primary-element);
		box-shadow: 0 0 0 4px rgb(0 130 201 / 35%), 0 2px 6px rgb(0 0 0 / 50%);
	}
}
</style>
