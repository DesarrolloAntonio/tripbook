/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type * as MapLibre from 'maplibre-gl'

import { tripPhotoPreviewUrl } from '../api/trips.ts'
import { n, t } from '../l10n.ts'
import { PHOTO_CLUSTER_LAYER, PHOTO_POINT_LAYER } from './tripMapData.ts'

/** The class of a thumbnail; TripMap styles it. */
export const THUMBNAIL_CLASS = 'trip-map-thumbnail'

/** Twice the size it is drawn at, for high-density screens. */
const PREVIEW_SIZE = 128

const SVG_NS = 'http://www.w3.org/2000/svg'
/** Material Design camera outline, used to distinguish photo counts from numbered stop pills. */
const CAMERA_ICON_PATH = 'M4 4h3l2-2h6l2 2h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2m8 3a5 5 0 0 0-5 5a5 5 0 0 0 5 5a5 5 0 0 0 5-5a5 5 0 0 0-5-5m0 2a3 3 0 0 1 3 3a3 3 0 0 1-3 3a3 3 0 0 1-3-3a3 3 0 0 1 3-3'

type LonLat = [number, number]

export interface ThumbnailActions {
	openPhoto: (photoId: string) => void
	openCluster: (clusterId: number, center: LonLat) => void
	/** A photo of the cluster, to stand for it. */
	photoOfCluster: (clusterId: number) => Promise<string | undefined>
	previewUrl?: (id: string, width: number, height: number) => string
}

interface ThumbnailEntry {
	marker: MapLibre.Marker
	center: LonLat
}

/**
 * Photo previews over the photos and clusters currently rendered on the map, which draws a dot
 * under each. The returned function matches them to what the map shows now: call it when the
 * map has moved or its photos changed.
 */
export function createThumbnails(maplibre: typeof MapLibre, map: MapLibre.Map, actions: ThumbnailActions): () => void {
	const markers = new Map<string, ThumbnailEntry>()

	const makeUrl = actions.previewUrl ?? tripPhotoPreviewUrl

	function show(feature: MapLibre.GeoJSONFeature, center: LonLat): ThumbnailEntry {
		const element = document.createElement('button')
		element.type = 'button'
		element.className = THUMBNAIL_CLASS
		const entry: ThumbnailEntry = {
			marker: new maplibre.Marker({ element }).setLngLat(center).addTo(map),
			center,
		}
		const clusterId: unknown = feature.properties.cluster_id
		if (typeof clusterId === 'number') {
			const count = Number(feature.properties.point_count)
			element.setAttribute('aria-label', Number.isFinite(count) && count > 0 ? n('tripbook', '%n photo', '%n photos', count) : t('tripbook', 'Open photo'))
			element.append(countBadge(String(feature.properties.point_count_abbreviated)))
			element.addEventListener('click', () => actions.openCluster(clusterId, entry.center))
			void actions.photoOfCluster(clusterId).then((photoId) => photoId === undefined ? undefined : element.prepend(preview(photoId, element, makeUrl)))
		} else {
			const photoId = String(feature.properties.id)
			element.setAttribute('aria-label', t('tripbook', 'Open photo'))
			element.append(preview(photoId, element, makeUrl))
			element.addEventListener('click', () => actions.openPhoto(photoId))
		}
		return entry
	}

	return () => {
		const shown = new Map<string, MapLibre.GeoJSONFeature>()
		// Query rendered layers so stale tiles from other zoom levels cannot leave displaced markers.
		for (const feature of map.queryRenderedFeatures({ layers: [PHOTO_CLUSTER_LAYER, PHOTO_POINT_LAYER] })) {
			shown.set(keyOf(feature), feature)
		}
		for (const [key, entry] of markers) {
			if (!shown.has(key)) {
				entry.marker.remove()
				markers.delete(key)
			}
		}
		for (const [key, feature] of shown) {
			const center = centerOf(feature)
			if (center === undefined) {
				continue
			}
			const existing = markers.get(key)
			if (existing === undefined) {
				markers.set(key, show(feature, center))
			} else {
				existing.center = center
				existing.marker.setLngLat(center)
			}
		}
	}
}

/** A cluster changes its id when it gains or loses photos, so its thumbnail follows. */
function keyOf(feature: MapLibre.GeoJSONFeature): string {
	const clusterId: unknown = feature.properties.cluster_id
	return clusterId === undefined ? `photo-${String(feature.properties.id)}` : `cluster-${String(clusterId)}`
}

function centerOf(feature: MapLibre.GeoJSONFeature): LonLat | undefined {
	if (feature.geometry.type !== 'Point') {
		return undefined
	}
	const [lon, lat] = feature.geometry.coordinates
	return lon === undefined || lat === undefined ? undefined : [lon, lat]
}

/** The preview of a photo; without one (file gone, format without previews) the thumbnail gives way to the dot under it. */
function preview(photoId: string, thumbnail: HTMLElement, makeUrl: (id: string, width: number, height: number) => string): HTMLImageElement {
	const image = document.createElement('img')
	image.alt = ''
	image.src = makeUrl(photoId, PREVIEW_SIZE, PREVIEW_SIZE)
	image.addEventListener('error', () => {
		thumbnail.hidden = true
	})
	return image
}

function cameraIcon(): SVGSVGElement {
	const svg = document.createElementNS(SVG_NS, 'svg')
	svg.setAttribute('viewBox', '0 0 24 24')
	svg.setAttribute('width', '12')
	svg.setAttribute('height', '12')
	svg.setAttribute('aria-hidden', 'true')
	svg.classList.add(`${THUMBNAIL_CLASS}__count-icon`)
	const path = document.createElementNS(SVG_NS, 'path')
	path.setAttribute('fill', 'currentColor')
	path.setAttribute('d', CAMERA_ICON_PATH)
	svg.append(path)
	return svg
}

function countBadge(count: string): HTMLElement {
	const badge = document.createElement('span')
	badge.className = `${THUMBNAIL_CLASS}__count`
	badge.append(cameraIcon(), document.createTextNode(count))
	return badge
}
